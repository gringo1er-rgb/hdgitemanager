<?php
/**
 * HD Gîte Manager — Private RFC 5545 iCal (.ics) feed controller (global or per lodging).
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'hdgitemanager/classes/HdGiteService.php';

class HdGiteManagerIcalModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        $expected = (string) Configuration::get('HDGITE_ICAL_TOKEN');
        $provided = (string) Tools::getValue('token');

        if ($expected === '' || !hash_equals($expected, $provided)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Accès refusé.';
            exit;
        }

        $lodgingId = (int) Tools::getValue('lodging');
        $filename = $lodgingId > 0 ? ('gite-' . $lodgingId . '.ics') : 'tous-les-gites.ics';

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Cache-Control: no-cache, must-revalidate');
        echo HdGiteService::generateIcal($lodgingId);
        exit;
    }
}
