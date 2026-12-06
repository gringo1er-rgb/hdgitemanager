<?php
/**
 * HD Gîte Manager — Dedicated standalone Front-Office booking page (/module/hdgitemanager/booking).
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class HdGiteManagerBookingModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        /** @var HdGiteManager $module */
        $module = $this->module;
        $lodgingId = (int) Tools::getValue('lodging');

        $this->context->smarty->assign(array(
            'hdg_showcase_html' => $module->renderFrontBookingShowcase($lodgingId),
        ));

        $this->setTemplate('module:hdgitemanager/views/templates/front/booking.tpl');
    }
}
