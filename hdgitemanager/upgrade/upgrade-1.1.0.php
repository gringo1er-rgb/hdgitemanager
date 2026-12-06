<?php
/**
 * HD Gîte Manager — Upgrade to 1.1.0:
 *  - Pending-payment confirmation status ("pending") with configurable auto-release timeout
 *  - Email reminder tracking columns (reminder_count, last_reminder_at)
 *  - Register actionPaymentConfirmation hook
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_1_0($module)
{
    if (method_exists($module, 'ensureSchemaUpToDate')) {
        $module->ensureSchemaUpToDate();
    }

    if (Configuration::get('HDGITE_PENDING_TIMEOUT_HOURS') === false) {
        Configuration::updateValue('HDGITE_PENDING_TIMEOUT_HOURS', '72');
    }
    if (Configuration::get('HDGITE_PENDING_AUTO_CANCEL_ORDER') === false) {
        Configuration::updateValue('HDGITE_PENDING_AUTO_CANCEL_ORDER', '1');
    }

    $module->registerHook('actionPaymentConfirmation');

    // Reconcile any existing v1.0.0 reservation marked 'confirmed' whose linked PS order is still unpaid & active
    if (class_exists('HdGiteService')) {
        HdGiteService::syncUnpaidOrdersToPending();
    }

    return true;
}
