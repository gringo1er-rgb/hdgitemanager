<?php
/**
 * HD Gîte Manager — Optional CRON controller to auto-release expired checkout holds & pending-payment bookings.
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'hdgitemanager/classes/HdGiteService.php';

class HdgitemanagerCronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent()
    {
        header('Content-Type: application/json; charset=utf-8');

        $global = HdGiteService::getGlobalConfig();
        $token = (string) Tools::getValue('token');
        if (empty($global['ical_token']) || !hash_equals((string) $global['ical_token'], $token)) {
            http_response_code(403);
            echo json_encode(array('ok' => false, 'error' => 'Invalid token.'));
            exit;
        }

        $stats = HdGiteService::purgeExpiredHolds();
        $depositRequestsSent = HdGiteService::sendDueDepositRequests();
        echo json_encode(array(
            'ok' => true,
            'expired_holds' => (int) $stats['expired_holds'],
            'expired_pending' => (int) $stats['expired_pending'],
            'cancelled_orders' => (int) $stats['cancelled_orders'],
            'deposit_requests_sent' => (int) $depositRequestsSent,
            'timestamp' => date('Y-m-d H:i:s'),
        ));
        exit;
    }
}
