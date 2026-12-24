<?php
/**
 * HD Gîte Manager — Upgrade to 1.3.0:
 *  - Mobile REST API endpoint (controllers/front/api.php) with owner & concierge token roles
 *  - Local ISO/IEC 18004 SVG QR code pairing in Back-Office tab "Application mobile"
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_3_0($module)
{
    if (method_exists($module, 'ensureSchemaUpToDate')) {
        $module->ensureSchemaUpToDate();
    }

    if (Configuration::get('HDGITE_API_ENABLED') === false) {
        Configuration::updateValue('HDGITE_API_ENABLED', '1');
    }

    return true;
}
