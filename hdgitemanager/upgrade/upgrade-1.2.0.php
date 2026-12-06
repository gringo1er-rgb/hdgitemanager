<?php
/**
 * HD Gîte Manager — Upgrade to 1.2.0:
 *  - Per-lodging security deposit configuration (amount, mode, external URL, instructions)
 *  - Per-reservation deposit lifecycle tracking (pending / received / returned / retained)
 *  - Email request & restitution confirmation + optional auto-request via CRON
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module)
{
    if (method_exists($module, 'ensureSchemaUpToDate')) {
        $module->ensureSchemaUpToDate();
    }

    if (Configuration::get('HDGITE_DEPOSIT_AUTO_REQUEST_DAYS') === false) {
        Configuration::updateValue('HDGITE_DEPOSIT_AUTO_REQUEST_DAYS', '0');
    }

    return true;
}
