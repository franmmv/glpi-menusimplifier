<?php

use Glpi\Plugin\Hooks;
use GlpiPlugin\Menusimplifier\MenuSimplifier;

function plugin_init_menusimplifier(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS[Hooks::REDEFINE_MENUS]['menusimplifier'] = [MenuSimplifier::class, 'redefineMenus'];
    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['menusimplifier'] = 'settings';
    $PLUGIN_HOOKS[Hooks::ADD_CSS]['menusimplifier'] = 'css/menusimplifier.css';
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['menusimplifier'] = 'js/menusimplifier.js';
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['menusimplifier'] = [
        Group::class => [MenuSimplifier::class, 'onGroupPurge'],
    ];
}

function plugin_version_menusimplifier(): array
{
    return [
        'name' => 'Menu Simplifier',
        'version' => '1.0.0',
        'author' => 'Fran M.',
        'license' => 'GPL-3.0-or-later',
        'requirements' => [
            'glpi' => [
                'min' => '12.0.2',
                'max' => '13.0.0',
            ],
        ],
    ];
}
