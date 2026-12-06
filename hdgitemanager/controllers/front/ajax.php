<?php
/**
 * HD Gîte Manager — Front AJAX controller (availability, real-time quote, transactional booking hold).
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'hdgitemanager/classes/HdGiteService.php';

class HdGiteManagerAjaxModuleFrontController extends ModuleFrontController
{
    public $ajax = true;

    public function initContent()
    {
        parent::initContent();
        header('Content-Type: application/json; charset=utf-8');

        $action = (string) Tools::getValue('action');

        try {
            switch ($action) {
                case 'availability':
                    $this->handleAvailability();
                    break;
                case 'quote':
                    $this->handleQuote();
                    break;
                case 'book':
                    $this->handleBook();
                    break;
                default:
                    $this->sendJson(array('ok' => false, 'error' => 'Action inconnue.'), 400);
            }
        } catch (Exception $e) {
            $this->sendJson(array('ok' => false, 'error' => 'Erreur serveur : ' . $e->getMessage()), 500);
        }
    }

    private function handleAvailability()
    {
        $lodgingId = (int) Tools::getValue('id_lodging');
        $from = (string) (Tools::getValue('from') ?: date('Y-m-d'));
        $to = (string) (Tools::getValue('to') ?: date('Y-m-d', strtotime('+18 months')));
        $cartId = isset($this->context->cart) ? (int) $this->context->cart->id : 0;

        $unavailable = HdGiteService::getUnavailableNights($lodgingId, $from, $to, $cartId);
        $this->sendJson(array('ok' => true, 'unavailable' => $unavailable));
    }

    private function handleQuote()
    {
        $payload = $this->readPayload();
        $lodgingId = (int) (isset($payload['id_lodging']) ? $payload['id_lodging'] : 0);
        $checkIn = (string) (isset($payload['check_in']) ? $payload['check_in'] : '');
        $checkOut = (string) (isset($payload['check_out']) ? $payload['check_out'] : '');
        $adults = (int) (isset($payload['adults']) ? $payload['adults'] : 2);
        $children = (int) (isset($payload['children']) ? $payload['children'] : 0);
        $extraIds = (isset($payload['extras']) && is_array($payload['extras'])) ? array_map('intval', $payload['extras']) : array();
        $cartId = isset($this->context->cart) ? (int) $this->context->cart->id : 0;

        $quote = HdGiteService::calculateQuote($lodgingId, $checkIn, $checkOut, $adults, $children, $extraIds, $cartId);
        $this->sendJson($quote, !empty($quote['ok']) ? 200 : 422);
    }

    private function handleBook()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->sendJson(array('ok' => false, 'error' => 'Méthode POST requise.'), 405);
            return;
        }

        $payload = $this->readPayload();
        $lodgingId = (int) (isset($payload['id_lodging']) ? $payload['id_lodging'] : 0);
        $checkIn = (string) (isset($payload['check_in']) ? $payload['check_in'] : '');
        $checkOut = (string) (isset($payload['check_out']) ? $payload['check_out'] : '');
        $adults = (int) (isset($payload['adults']) ? $payload['adults'] : 2);
        $children = (int) (isset($payload['children']) ? $payload['children'] : 0);
        $extraIds = (isset($payload['extras']) && is_array($payload['extras'])) ? array_map('intval', $payload['extras']) : array();

        $lodging = HdGiteService::getLodging($lodgingId);
        if (!$lodging || !(int) $lodging['active']) {
            $this->sendJson(array('ok' => false, 'error' => 'Hébergement introuvable.'), 404);
            return;
        }

        /** @var HdGiteManager $module */
        $module = $this->module;
        $productId = $module->ensureVirtualProduct($lodging);
        if ($productId <= 0) {
            $this->sendJson(array('ok' => false, 'error' => 'Produit virtuel de réservation introuvable.'), 500);
            return;
        }

        $cart = $this->context->cart;
        if (!$cart instanceof Cart || (int) $cart->id <= 0) {
            $cart = new Cart();
            $cart->id_lang = (int) $this->context->language->id;
            $cart->id_currency = (int) $this->context->currency->id;
            $cart->id_shop = (int) $this->context->shop->id;
            $cart->id_shop_group = (int) $this->context->shop->id_shop_group;
            if (isset($this->context->customer) && (int) $this->context->customer->id > 0) {
                $cart->id_customer = (int) $this->context->customer->id;
                $cart->secure_key = (string) $this->context->customer->secure_key;
            }
            $cart->add();
            $this->context->cart = $cart;
            $this->context->cookie->id_cart = (int) $cart->id;
            $this->context->cookie->write();
        }

        $result = HdGiteService::createOrUpdateHold(
            (int) $cart->id,
            $lodgingId,
            $checkIn,
            $checkOut,
            $adults,
            $children,
            $extraIds
        );

        if (empty($result['ok'])) {
            $this->sendJson($result, 422);
            return;
        }

        // Keep cart focused on the booked stay
        foreach ($cart->getProducts() as $existing) {
            $cart->deleteProduct((int) $existing['id_product'], (int) $existing['id_product_attribute']);
        }

        $added = $cart->updateQty(1, $productId, 0, false, 'up', 0, null, true, true);
        if (!$added) {
            $this->sendJson(array('ok' => false, 'error' => "Impossible d'ajouter le séjour au panier."), 500);
            return;
        }

        $cart->update();
        $checkoutUrl = $this->context->link->getPageLink('order', true);

        $this->sendJson(array(
            'ok' => true,
            'checkout_url' => $checkoutUrl,
            'total_price' => $result['total_price'],
            'nights' => $result['nights'],
        ));
    }

    private function readPayload()
    {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_REQUEST;
    }

    private function sendJson(array $data, $status = 200)
    {
        http_response_code((int) $status);
        echo json_encode($data);
        exit;
    }
}
