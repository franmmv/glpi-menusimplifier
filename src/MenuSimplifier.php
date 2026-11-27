<?php

namespace GlpiPlugin\Menusimplifier;

use CommonDBTM;
use Glpi\Dashboard\Dashboard;
use Group;
use Html;
use Session;

final class MenuSimplifier
{
    public const TABLE = 'glpi_plugin_menusimplifier_rules';
    public const DASHBOARD_KEY = '__dashboard__';
    public const GLOBAL_GROUP_ID = 0;

    /** @var array<string, array<int, array{hidden_sections: array<string, true>, hidden_items: array<string, array<string, true>>}>> */
    private static array $rulesCache = [];

    /**
     * Hook callback for Hooks::REDEFINE_MENUS.
     *
     * Hides sections and buttons configured globally (all groups, groups_id = 0)
     * and for the user's GLPI groups.
     * Global hides apply to everyone; when a user belongs to multiple configured
     * groups, union semantics apply among their group rules.
     */
    public static function redefineMenus(array $menu): array
    {
        if (!Session::getLoginUserID()) {
            return $menu;
        }

        $group_ids = self::currentUserGroupIds();
        $lookup_ids = array_merge([self::GLOBAL_GROUP_ID], $group_ids);
        $loaded_rules = self::loadActiveRulesForGroups($lookup_ids);
        if ($loaded_rules === []) {
            return $menu;
        }

        $global_rule = $loaded_rules[self::GLOBAL_GROUP_ID] ?? null;
        unset($loaded_rules[self::GLOBAL_GROUP_ID]);
        $group_rules = $loaded_rules;

        if ($global_rule === null && $group_rules === []) {
            return $menu;
        }

        $protect_config_plugin = Session::haveRight('config', UPDATE);

        $is_hidden_in_rule = static function (array $rule, string $sector, ?string $item = null): bool {
            return isset($rule['hidden_sections'][$sector])
                || ($item !== null && isset($rule['hidden_items'][$sector][$item]));
        };

        $is_hidden = static function (string $sector, ?string $item = null) use ($global_rule, $group_rules, $is_hidden_in_rule): bool {
            if ($global_rule !== null && $is_hidden_in_rule($global_rule, $sector, $item)) {
                return true;
            }
            if ($group_rules === []) {
                return false;
            }
            foreach ($group_rules as $rule) {
                if (!$is_hidden_in_rule($rule, $sector, $item)) {
                    return false;
                }
            }
            return true;
        };

        foreach ($menu as $sector => $section) {
            if (!is_array($section) || ($section['display'] ?? true) === false) {
                continue;
            }

            $sector_key = (string) $sector;
            $has_subitems = false;
            if (isset($section['content']) && is_array($section['content'])) {
                foreach ($section['content'] as $sublevel) {
                    if (is_array($sublevel) && isset($sublevel['page'])) {
                        $has_subitems = true;
                        break;
                    }
                }
            }

            if ($has_subitems || isset($section['default_dashboard'])) {
                if (isset($section['default_dashboard']) && $is_hidden($sector_key, self::DASHBOARD_KEY)) {
                    unset($menu[$sector]['default_dashboard']);
                }

                if (isset($section['content']) && is_array($section['content'])) {
                    foreach ($section['content'] as $item_key => $sublevel) {
                        if (!is_array($sublevel) || !isset($sublevel['page'])) {
                            continue;
                        }
                        $item_str = (string) $item_key;
                        if ($protect_config_plugin && $sector_key === 'config' && $item_str === 'plugin') {
                            continue;
                        }
                        if ($is_hidden($sector_key, $item_str)) {
                            unset($menu[$sector]['content'][$item_key]);
                        }
                    }
                }

                $remaining_visible = isset($menu[$sector]['default_dashboard']);
                if (!$remaining_visible && isset($menu[$sector]['content']) && is_array($menu[$sector]['content'])) {
                    foreach ($menu[$sector]['content'] as $sublevel) {
                        if (is_array($sublevel) && isset($sublevel['page'])) {
                            $remaining_visible = true;
                            break;
                        }
                    }
                }

                if (!$remaining_visible) {
                    unset($menu[$sector]);
                }
            } elseif (isset($section['default'])) {
                if ($is_hidden($sector_key, null)) {
                    unset($menu[$sector]);
                }
            }
        }

        return $menu;
    }

    /**
     * Cleans up rules when a GLPI Group is purged.
     */
    public static function onGroupPurge(CommonDBTM $item): void
    {
        if ($item instanceof Group && $item->getID() > 0) {
            self::deleteRule((int) $item->getID());
        }
    }

    /**
     * Returns the unfiltered GLPI menu catalog for the settings UI.
     *
     * @return array<int, array{
     *     key: string,
     *     title: string,
     *     icon: string,
     *     items: array<int, array{key: string, title: string, icon: string, protected: bool}>
     * }>
     */
    public static function getMenuCatalog(): array
    {
        $raw_menu = Html::generateMenuSession(true);
        $catalog = [];

        foreach ($raw_menu as $sector => $section) {
            if (!is_array($section) || ($section['display'] ?? true) === false) {
                continue;
            }

            $sector_key = (string) $sector;
            $items = [];

            if (isset($section['default_dashboard'])) {
                $items[] = [
                    'key' => self::DASHBOARD_KEY,
                    'title' => __('Dashboard'),
                    'icon' => Dashboard::getIcon(),
                    'protected' => false,
                ];
            }

            if (isset($section['content']) && is_array($section['content'])) {
                foreach ($section['content'] as $item_key => $sublevel) {
                    if (!is_array($sublevel) || !isset($sublevel['page'])) {
                        continue;
                    }
                    $item_str = (string) $item_key;
                    $items[] = [
                        'key' => $item_str,
                        'title' => trim(strip_tags((string) ($sublevel['title'] ?? $item_str))),
                        'icon' => (string) ($sublevel['icon'] ?? 'ti ti-point'),
                        'protected' => ($sector_key === 'config' && $item_str === 'plugin'),
                    ];
                }
            }

            if ($items === []) {
                continue;
            }

            $catalog[] = [
                'key' => $sector_key,
                'title' => trim(strip_tags((string) ($section['title'] ?? $sector_key))),
                'icon' => (string) ($section['icon'] ?? 'ti ti-folder'),
                'items' => $items,
            ];
        }

        return $catalog;
    }

    /**
     * Lists all GLPI groups ordered by full name.
     *
     * @return array<int, array{id: int, name: string, completename: string}>
     */
    public static function getGroups(): array
    {
        global $DB;

        $groups = [];
        $iterator = $DB->request([
            'SELECT' => ['id', 'name', 'completename'],
            'FROM' => Group::getTable(),
            'ORDER' => ['completename ASC', 'name ASC'],
        ]);

        foreach ($iterator as $row) {
            $id = (int) $row['id'];
            $groups[$id] = [
                'id' => $id,
                'name' => (string) $row['name'],
                'completename' => (string) ($row['completename'] ?: $row['name']),
            ];
        }

        return $groups;
    }

    /**
     * Returns all stored rules indexed by groups_id.
     *
     * @return array<int, array{groups_id: int, enabled: bool, hidden_sections: string[], hidden_items: array<string, string[]>}>
     */
    public static function getAllRules(): array
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            return [];
        }

        $rules = [];
        $iterator = $DB->request([
            'FROM' => self::TABLE,
        ]);

        foreach ($iterator as $row) {
            $gid = (int) $row['groups_id'];
            $rules[$gid] = [
                'groups_id' => $gid,
                'enabled' => (bool) $row['enabled'],
                'hidden_sections' => self::decodeStringList((string) $row['hidden_sections']),
                'hidden_items' => self::decodeItemsMap((string) $row['hidden_items']),
            ];
        }

        return $rules;
    }

    /**
     * Returns a single group's rule, or null if not configured.
     *
     * @return array{groups_id: int, enabled: bool, hidden_sections: string[], hidden_items: array<string, string[]>}|null
     */
    public static function getRule(int $groups_id): ?array
    {
        global $DB;

        if ($groups_id < 0 || !$DB->tableExists(self::TABLE)) {
            return null;
        }

        $iterator = $DB->request([
            'FROM' => self::TABLE,
            'WHERE' => ['groups_id' => $groups_id],
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return [
                'groups_id' => (int) $row['groups_id'],
                'enabled' => (bool) $row['enabled'],
                'hidden_sections' => self::decodeStringList((string) $row['hidden_sections']),
                'hidden_items' => self::decodeItemsMap((string) $row['hidden_items']),
            ];
        }

        return null;
    }

    /**
     * Inserts or updates the menu rule for a group (or GLOBAL_GROUP_ID = 0 for all groups).
     *
     * @param string[] $hidden_sections
     * @param array<string, string[]> $hidden_items
     */
    public static function saveRule(
        int $groups_id,
        bool $enabled,
        array $hidden_sections,
        array $hidden_items
    ): void {
        global $DB;

        if ($groups_id < 0 || !$DB->tableExists(self::TABLE)) {
            return;
        }

        $payload = [
            'enabled' => $enabled ? 1 : 0,
            'hidden_sections' => json_encode(array_values(array_unique($hidden_sections)), JSON_THROW_ON_ERROR),
            'hidden_items' => json_encode($hidden_items, JSON_THROW_ON_ERROR),
        ];

        if (self::getRule($groups_id) !== null) {
            $DB->update(self::TABLE, $payload, ['groups_id' => $groups_id]);
        } else {
            $DB->insert(self::TABLE, ['groups_id' => $groups_id] + $payload);
        }

        self::$rulesCache = [];
    }

    /**
     * Deletes the menu rule for a group (restoring default GLPI behavior).
     */
    public static function deleteRule(int $groups_id): void
    {
        global $DB;

        if ($groups_id < 0 || !$DB->tableExists(self::TABLE)) {
            return;
        }

        $DB->delete(self::TABLE, ['groups_id' => $groups_id]);
        self::$rulesCache = [];
    }

    /**
     * @return int[]
     */
    private static function currentUserGroupIds(): array
    {
        $raw = $_SESSION['glpigroups'] ?? [];
        if (!is_array($raw) || $raw === []) {
            return [];
        }

        $ids = [];
        foreach ($raw as $id) {
            $int_id = (int) $id;
            if ($int_id > 0) {
                $ids[$int_id] = $int_id;
            }
        }

        return array_values($ids);
    }

    /**
     * Loads enabled rules for the given group IDs, with per-request caching.
     *
     * @param int[] $group_ids
     * @return array<int, array{hidden_sections: array<string, true>, hidden_items: array<string, array<string, true>>}>
     */
    private static function loadActiveRulesForGroups(array $group_ids): array
    {
        global $DB;

        sort($group_ids);
        $cache_key = implode(',', $group_ids);
        if (isset(self::$rulesCache[$cache_key])) {
            return self::$rulesCache[$cache_key];
        }

        if (!$DB->tableExists(self::TABLE)) {
            self::$rulesCache[$cache_key] = [];
            return [];
        }

        $rules = [];
        $iterator = $DB->request([
            'FROM' => self::TABLE,
            'WHERE' => [
                'groups_id' => $group_ids,
                'enabled' => 1,
            ],
        ]);

        foreach ($iterator as $row) {
            $sections_set = [];
            foreach (self::decodeStringList((string) $row['hidden_sections']) as $sector) {
                $sections_set[$sector] = true;
            }

            $items_set = [];
            foreach (self::decodeItemsMap((string) $row['hidden_items']) as $sector => $items) {
                foreach ($items as $item_key) {
                    $items_set[$sector][$item_key] = true;
                }
            }

            $rules[(int) $row['groups_id']] = [
                'hidden_sections' => $sections_set,
                'hidden_items' => $items_set,
            ];
        }

        self::$rulesCache[$cache_key] = $rules;
        return $rules;
    }

    /**
     * @return string[]
     */
    private static function decodeStringList(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $val) {
            if (is_string($val) && $val !== '') {
                $result[] = $val;
            }
        }
        return array_values(array_unique($result));
    }

    /**
     * @return array<string, string[]>
     */
    private static function decodeItemsMap(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $sector => $items) {
            if (!is_string($sector) || $sector === '' || !is_array($items)) {
                continue;
            }
            $clean_items = [];
            foreach ($items as $item) {
                if (is_string($item) && $item !== '') {
                    $clean_items[] = $item;
                }
            }
            if ($clean_items !== []) {
                $result[$sector] = array_values(array_unique($clean_items));
            }
        }

        return $result;
    }
}
