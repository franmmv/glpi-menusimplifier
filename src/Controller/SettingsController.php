<?php

namespace GlpiPlugin\Menusimplifier\Controller;

use Config;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DependencyInjection\PublicService;
use GlpiPlugin\Menusimplifier\MenuSimplifier;
use Html;
use Session;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SettingsController implements PublicService
{
    #[Route('/settings', name: 'settings', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        Session::checkCentralAccess();
        Session::checkRight('config', $request->isMethod('POST') ? UPDATE : READ);
        Config::checkReAuthenticationOrRedirect();

        $groups = MenuSimplifier::getGroups();
        $catalog = MenuSimplifier::getMenuCatalog();
        $base_url = $request->getBaseUrl() . $request->getPathInfo();

        if ($request->isMethod('POST')) {
            $groups_id = $request->request->getInt('groups_id', -1);
            $action = $request->request->getString('action', 'save');
            $is_global = ($groups_id === MenuSimplifier::GLOBAL_GROUP_ID);

            if (!$is_global && ($groups_id < 0 || !isset($groups[$groups_id]))) {
                Session::addMessageAfterRedirect('Selecciona un grupo válido.', false, ERROR);
                return new RedirectResponse($base_url, 303);
            }

            $target_label = $is_global
                ? 'Todos los grupos (Global)'
                : $groups[$groups_id]['completename'];

            if ($action === 'reset') {
                MenuSimplifier::deleteRule($groups_id);
                Session::addMessageAfterRedirect(
                    sprintf('Se restableció el menú por defecto para «%s».', $target_label)
                );
                return new RedirectResponse($base_url . '?groups_id=' . $groups_id, 303);
            }

            if ($action === 'copy') {
                $source_raw = $request->request->getString('copy_from_groups_id', '');
                $source_id = $source_raw === '' ? -1 : (int) $source_raw;
                $source_rule = $source_id >= 0 ? MenuSimplifier::getRule($source_id) : null;
                if ($source_rule === null) {
                    Session::addMessageAfterRedirect('El grupo origen seleccionado no tiene ninguna configuración guardada.', false, WARNING);
                } else {
                    MenuSimplifier::saveRule(
                        $groups_id,
                        $source_rule['enabled'],
                        $source_rule['hidden_sections'],
                        $source_rule['hidden_items']
                    );
                    $source_label = $source_id === MenuSimplifier::GLOBAL_GROUP_ID
                        ? 'Todos los grupos (Global)'
                        : ($groups[$source_id]['completename'] ?? (string) $source_id);
                    Session::addMessageAfterRedirect(
                        sprintf('Se copió la configuración de «%s» a «%s».', $source_label, $target_label)
                    );
                }
                return new RedirectResponse($base_url . '?groups_id=' . $groups_id, 303);
            }

            $enabled = $request->request->getBoolean('enabled');
            $visible_sections_raw = $request->request->all('visible_sections');
            $visible_items_raw = $request->request->all('visible_items');

            $visible_sections = array_flip(array_filter($visible_sections_raw, 'is_string'));
            $hidden_sections = [];
            $hidden_items = [];

            foreach ($catalog as $section) {
                $sector_key = $section['key'];
                $section_checked = isset($visible_sections[$sector_key]);
                $submitted_items = $visible_items_raw[$sector_key] ?? [];
                $visible_item_set = is_array($submitted_items)
                    ? array_flip(array_filter($submitted_items, 'is_string'))
                    : [];

                if (!$section_checked) {
                    $hidden_sections[] = $sector_key;
                    continue;
                }

                $sector_hidden = [];
                foreach ($section['items'] as $item) {
                    if (!isset($visible_item_set[$item['key']])) {
                        $sector_hidden[] = $item['key'];
                    }
                }

                if (count($sector_hidden) === count($section['items'])) {
                    $hidden_sections[] = $sector_key;
                } elseif ($sector_hidden !== []) {
                    $hidden_items[$sector_key] = $sector_hidden;
                }
            }

            MenuSimplifier::saveRule($groups_id, $enabled, $hidden_sections, $hidden_items);
            Session::addMessageAfterRedirect(
                sprintf('Configuración del menú guardada para «%s».', $target_label)
            );

            return new RedirectResponse($base_url . '?groups_id=' . $groups_id, 303);
        }

        $rules = MenuSimplifier::getAllRules();
        $has_query_group = $request->query->has('groups_id');
        $selected_group_id = $has_query_group
            ? $request->query->getInt('groups_id', MenuSimplifier::GLOBAL_GROUP_ID)
            : MenuSimplifier::GLOBAL_GROUP_ID;

        if ($selected_group_id !== MenuSimplifier::GLOBAL_GROUP_ID && !isset($groups[$selected_group_id])) {
            $selected_group_id = MenuSimplifier::GLOBAL_GROUP_ID;
        }

        $is_global_selected = ($selected_group_id === MenuSimplifier::GLOBAL_GROUP_ID);
        $current_rule = $rules[$selected_group_id] ?? null;
        $global_rule = $rules[MenuSimplifier::GLOBAL_GROUP_ID] ?? null;
        $global_rule_active = $global_rule !== null && $global_rule['enabled'];

        $total_items = 0;
        foreach ($catalog as $section) {
            $total_items += count($section['items']);
        }

        $summarize_rule = static function (?array $rule) use ($catalog, $total_items): array {
            $hidden_count = 0;
            if ($rule !== null && $rule['enabled']) {
                $hidden_sec_set = array_flip($rule['hidden_sections']);
                foreach ($catalog as $section) {
                    if (isset($hidden_sec_set[$section['key']])) {
                        $hidden_count += count($section['items']);
                    } else {
                        $hidden_count += count($rule['hidden_items'][$section['key']] ?? []);
                    }
                }
            }
            return [
                'has_rule' => $rule !== null,
                'enabled' => $rule !== null && $rule['enabled'],
                'hidden_count' => $hidden_count,
                'visible_count' => max(0, $total_items - $hidden_count),
            ];
        };

        $global_summary = $summarize_rule($global_rule);
        $group_summaries = [];
        foreach ($groups as $gid => $group) {
            $group_summaries[$gid] = $summarize_rule($rules[$gid] ?? null);
        }

        $hidden_sections_set = $current_rule !== null ? array_flip($current_rule['hidden_sections']) : [];
        $global_hidden_sections_set = $global_rule_active ? array_flip($global_rule['hidden_sections']) : [];

        $sections_view = [];
        foreach ($catalog as $section) {
            $sector_key = $section['key'];
            $sector_hidden = isset($hidden_sections_set[$sector_key]);
            $hidden_items_set = $current_rule !== null
                ? array_flip($current_rule['hidden_items'][$sector_key] ?? [])
                : [];
            $global_sector_hidden = isset($global_hidden_sections_set[$sector_key]);
            $global_hidden_items_set = $global_rule_active
                ? array_flip($global_rule['hidden_items'][$sector_key] ?? [])
                : [];

            $items_view = [];
            $visible_count = 0;
            foreach ($section['items'] as $item) {
                $is_visible = !$sector_hidden && !isset($hidden_items_set[$item['key']]);
                if ($is_visible) {
                    $visible_count++;
                }
                $hidden_globally = !$is_global_selected
                    && ($global_sector_hidden || isset($global_hidden_items_set[$item['key']]));
                $items_view[] = $item + [
                    'visible' => $is_visible,
                    'hidden_globally' => $hidden_globally,
                ];
            }

            $sections_view[] = [
                'key' => $sector_key,
                'title' => $section['title'],
                'icon' => $section['icon'],
                'visible' => !$sector_hidden && $visible_count > 0,
                'visible_count' => $visible_count,
                'total_count' => count($items_view),
                'items' => $items_view,
            ];
        }

        $selected_group = $is_global_selected
            ? ['id' => MenuSimplifier::GLOBAL_GROUP_ID, 'name' => 'Todos los grupos', 'completename' => 'Todos los grupos (Global)']
            : $groups[$selected_group_id];

        Html::header('Menu Simplifier', $request->getRequestUri(), 'config', 'plugin');
        TemplateRenderer::getInstance()->display('@menusimplifier/settings.html.twig', [
            'base_url' => $base_url,
            'editable' => Session::haveRight('config', UPDATE),
            'groups' => $groups,
            'global_summary' => $global_summary,
            'group_summaries' => $group_summaries,
            'selected_group_id' => $selected_group_id,
            'is_global_selected' => $is_global_selected,
            'selected_group' => $selected_group,
            'current_rule' => $current_rule,
            'sections' => $sections_view,
            'total_items' => $total_items,
        ]);
        Html::footer();

        return new Response();
    }
}
