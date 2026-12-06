<?php
/**
 * HD Gîte Manager — Back-Office Sidebar Tab Controller (PS 1.7.x to 9.x.x).
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminHdGiteManagerController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
        $this->meta_title = 'HD Gîte Manager — Gestion des Gîtes';
    }

    public function initContent()
    {
        parent::initContent();

        /** @var HdGiteManager $module */
        $module = $this->module;
        $baseUrl = $this->context->link->getAdminLink('AdminHdGiteManager', true);
        $this->content = $module->renderAdminPanel($baseUrl);

        $this->context->smarty->assign(array(
            'content' => $this->content,
        ));
    }
}
