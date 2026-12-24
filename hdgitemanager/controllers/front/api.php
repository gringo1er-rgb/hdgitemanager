<?php
/**
 * HD Gîte Manager — Mobile REST JSON API for the Android companion app.
 * URL  : /index.php?fc=module&module=hdgitemanager&controller=api&action=<action>
 * Auth : Header "X-Api-Token" (or query/body param "apitoken").
 * Roles: "owner" (full access) | "concierge" (read-only schedule, guests & options, zero financial data).
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'hdgitemanager/classes/HdGiteService.php';

class HdgitemanagerApiModuleFrontController extends ModuleFrontController
{
    /** @var string 'owner'|'concierge' */
    private $role = 'owner';

    /** @var int */
    private $idLang = 1;

    /**
     * Keep mobile API accessible even when the shop is in maintenance mode
     * (all non-ping endpoints remain strictly protected by SHA-256 API tokens).
     */
    protected function displayMaintenancePage()
    {
        // Intentionally empty so maintenance mode does not block the mobile API.
    }

    public function postProcess()
    {
        ini_set('display_errors', '0');
        try {
            $this->idLang = (int) Configuration::get('PS_LANG_DEFAULT') ?: 1;
            $this->route();
        } catch (Throwable $e) {
            $this->respond(array(
                'ok' => false,
                'error' => 'server',
                'message' => $e->getMessage(),
            ), 500);
        }
    }

    private function route()
    {
        $action = (string) Tools::getValue('action', 'ping');

        if ($action === 'ping') {
            $this->actionPing();
            return;
        }

        $this->authenticate();

        switch ($action) {
            case 'dashboard':
                $this->actionDashboard();
                break;
            case 'lodgings':
                $this->actionLodgings();
                break;
            case 'calendar':
                $this->actionCalendar();
                break;
            case 'reservations':
                $this->actionReservations();
                break;
            case 'reservation':
                $this->actionReservationDetail();
                break;
            case 'rates':
                $this->requireOwner();
                $this->actionRates();
                break;
            case 'confirm_reservation':
                $this->requireOwner();
                $this->actionConfirmReservation();
                break;
            case 'cancel_reservation':
                $this->requireOwner();
                $this->actionCancelReservation();
                break;
            case 'send_pending_reminder':
                $this->requireOwner();
                $this->actionSendPendingReminder();
                break;
            case 'add_manual_booking':
                $this->requireOwner();
                $this->actionAddManualBooking();
                break;
            case 'send_deposit_request':
                $this->requireOwner();
                $this->actionSendDepositRequest();
                break;
            case 'mark_deposit_received':
                $this->requireOwner();
                $this->actionMarkDepositReceived();
                break;
            case 'mark_deposit_returned':
                $this->requireOwner();
                $this->actionMarkDepositReturned();
                break;
            case 'mark_deposit_retained':
                $this->requireOwner();
                $this->actionMarkDepositRetained();
                break;
            case 'update_notes':
                $this->requireOwner();
                $this->actionUpdateNotes();
                break;
            case 'toggle_lodging':
                $this->requireOwner();
                $this->actionToggleLodging();
                break;
            case 'update_lodging_rates':
                $this->requireOwner();
                $this->actionUpdateLodgingRates();
                break;
            case 'toggle_season':
                $this->requireOwner();
                $this->actionToggleSeason();
                break;
            case 'toggle_extra':
                $this->requireOwner();
                $this->actionToggleExtra();
                break;
            default:
                $this->respond(array(
                    'ok' => false,
                    'error' => 'bad_request',
                    'message' => 'Action inconnue : ' . $action,
                ), 400);
        }
    }

    private function extractToken()
    {
        if (!empty($_SERVER['HTTP_X_API_TOKEN'])) {
            return trim((string) $_SERVER['HTTP_X_API_TOKEN']);
        }
        if (!empty($_SERVER['REDIRECT_HTTP_X_API_TOKEN'])) {
            return trim((string) $_SERVER['REDIRECT_HTTP_X_API_TOKEN']);
        }
        if (function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $k => $v) {
                if (strtolower((string) $k) === 'x-api-token' && trim((string) $v) !== '') {
                    return trim((string) $v);
                }
            }
        }
        return trim((string) Tools::getValue('apitoken', ''));
    }

    private function authenticate()
    {
        if (!HdGiteManager::apiEnabled()) {
            $this->respond(array(
                'ok' => false,
                'error' => 'disabled',
                'message' => 'API mobile désactivée depuis le back-office PrestaShop.',
            ), 403);
        }

        $token = $this->extractToken();
        $role = HdGiteManager::resolveTokenRole($token);
        if ($role === null) {
            $this->respond(array(
                'ok' => false,
                'error' => 'unauthorized',
                'message' => 'Token API invalide ou manquant.',
            ), 401);
        }
        $this->role = $role;
    }

    private function requireOwner()
    {
        if ($this->role !== HdGiteManager::ROLE_OWNER) {
            $this->respond(array(
                'ok' => false,
                'error' => 'forbidden',
                'message' => 'Action réservée au profil Propriétaire.',
            ), 403);
        }
    }

    private function readInput()
    {
        $raw = @file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST + $_GET;
    }

    private function getParam(array $input, $key, $default = '')
    {
        return isset($input[$key]) ? $input[$key] : $default;
    }

    /* =========================================================================
     * READ ACTIONS
     * ========================================================================= */

    private function actionPing()
    {
        $token = $this->extractToken();
        $authRequired = (int) Tools::getValue('auth', 0) === 1 || $token !== '';
        $role = null;

        if ($authRequired) {
            if (!HdGiteManager::apiEnabled()) {
                $this->respond(array(
                    'ok' => false,
                    'error' => 'disabled',
                    'message' => 'API mobile désactivée depuis le back-office PrestaShop.',
                ), 403);
            }
            $role = HdGiteManager::resolveTokenRole($token);
            if ($role === null) {
                $this->respond(array(
                    'ok' => false,
                    'error' => 'unauthorized',
                    'message' => 'Token API invalide ou révoqué.',
                ), 401);
            }
        }

        $cfg = HdGiteService::getGlobalConfig();
        $currencyObj = Currency::getCurrencyInstance((int) Configuration::get('PS_CURRENCY_DEFAULT'));
        $currencyCode = ($currencyObj && !empty($currencyObj->iso_code)) ? (string) $currencyObj->iso_code : 'EUR';

        $this->respond(array(
            'ok' => true,
            'data' => array(
                'shop_name' => (string) Configuration::get('PS_SHOP_NAME'),
                'ps_version' => _PS_VERSION_,
                'module_version' => (string) $this->module->version,
                'today' => date('Y-m-d'),
                'now' => date('Y-m-d H:i:s'),
                'timezone' => date_default_timezone_get(),
                'currency' => $currencyCode,
                'role' => $role ?: 'anonymous',
                'accent_color' => $cfg['accent_color'],
                'secondary_color' => $cfg['secondary_color'],
            ),
        ));
    }

    private function actionDashboard()
    {
        HdGiteService::purgeExpiredHolds();

        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $month = date('Y-m');
        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t');
        $daysInMonth = (int) date('t');

        $lodgings = HdGiteService::getLodgings(false);
        $activeLodgingCount = 0;
        foreach ($lodgings as $l) {
            if ((int) $l['active'] === 1) {
                $activeLodgingCount++;
            }
        }

        $allReservations = $this->fetchEnrichedReservations();

        $arrivalsToday = array();
        $departuresToday = array();
        $arrivalsTomorrow = array();
        $pendingReservations = array();
        $depositsActionNeeded = array();
        $upcomingCount = 0;
        $latestResId = 0;
        $latestPendingId = 0;

        $confirmedRevenue = 0.0;
        $pendingRevenue = 0.0;
        $touristTaxMonth = 0.0;
        $activeDepositsTotal = 0.0;
        $activeDepositsCount = 0;
        $occupiedNightsSet = array();

        $monthStartDt = new DateTimeImmutable($monthStart);
        $monthEndDt = new DateTimeImmutable($monthEnd);

        foreach ($allReservations as $res) {
            $idRes = (int) $res['id_reservation'];
            if ($idRes > $latestResId) {
                $latestResId = $idRes;
            }

            $status = (string) $res['status'];
            $isActiveStay = ($status === HdGiteService::STATUS_CONFIRMED || $status === HdGiteService::STATUS_PENDING);

            if ($isActiveStay && $res['check_in'] === $today) {
                $arrivalsToday[] = $res;
            }
            if ($isActiveStay && $res['check_out'] === $today) {
                $departuresToday[] = $res;
            }
            if ($isActiveStay && $res['check_in'] === $tomorrow) {
                $arrivalsTomorrow[] = $res;
            }
            if ($status === HdGiteService::STATUS_PENDING) {
                $pendingReservations[] = $res;
                if ($idRes > $latestPendingId) {
                    $latestPendingId = $idRes;
                }
            }
            if ($status === HdGiteService::STATUS_CONFIRMED && $res['check_out'] >= $today) {
                $upcomingCount++;
            }

            // Deposits needing attention (owner only)
            if (
                $this->role === HdGiteManager::ROLE_OWNER
                && $isActiveStay
                && (float) $res['deposit_amount'] > 0
                && in_array((string) $res['deposit_status'], array(HdGiteService::DEPOSIT_STATUS_PENDING, HdGiteService::DEPOSIT_STATUS_RECEIVED), true)
            ) {
                $depositsActionNeeded[] = $res;
                if ((string) $res['deposit_status'] === HdGiteService::DEPOSIT_STATUS_RECEIVED) {
                    $activeDepositsTotal += (float) $res['deposit_amount'];
                    $activeDepositsCount++;
                }
            }

            // Monthly KPIs (overlap with current month)
            if (
                in_array($status, array(HdGiteService::STATUS_CONFIRMED, HdGiteService::STATUS_PENDING, HdGiteService::STATUS_BLOCKED), true)
                && $res['check_out'] > $monthStart
                && $res['check_in'] <= $monthEnd
            ) {
                $cur = new DateTimeImmutable($res['check_in']);
                $end = new DateTimeImmutable($res['check_out']);
                if ($cur < $monthStartDt) {
                    $cur = $monthStartDt;
                }
                while ($cur < $end && $cur <= $monthEndDt) {
                    $occupiedNightsSet[$res['id_lodging'] . ':' . $cur->format('Y-m-d')] = true;
                    $cur = $cur->modify('+1 day');
                }
            }

            // Monthly financials based on check_in within current month
            if ($this->role === HdGiteManager::ROLE_OWNER && $res['check_in'] >= $monthStart && $res['check_in'] <= $monthEnd) {
                if ($status === HdGiteService::STATUS_CONFIRMED) {
                    $confirmedRevenue += (float) $res['total_price'];
                    $touristTaxMonth += (float) $res['tourist_tax'];
                } elseif ($status === HdGiteService::STATUS_PENDING) {
                    $pendingRevenue += (float) $res['total_price'];
                }
            }
        }

        $occupiedNights = count($occupiedNightsSet);
        $availableNights = max(1, max(1, $activeLodgingCount) * $daysInMonth);
        $occupancyRate = round(($occupiedNights / $availableNights) * 100, 1);

        // Sort pending by nearest expiration first
        usort($pendingReservations, function ($a, $b) {
            $ea = !empty($a['hold_expires_at']) ? $a['hold_expires_at'] : '9999-12-31 23:59:59';
            $eb = !empty($b['hold_expires_at']) ? $b['hold_expires_at'] : '9999-12-31 23:59:59';
            return strcmp($ea, $eb);
        });

        $this->respond(array(
            'ok' => true,
            'role' => $this->role,
            'shop_name' => (string) Configuration::get('PS_SHOP_NAME'),
            'today' => $today,
            'month' => $month,
            'kpis' => array(
                'occupancy_rate' => $occupancyRate,
                'occupied_nights' => $occupiedNights,
                'available_nights' => $availableNights,
                'confirmed_revenue' => $this->role === HdGiteManager::ROLE_OWNER ? round($confirmedRevenue, 2) : 0.0,
                'pending_revenue' => $this->role === HdGiteManager::ROLE_OWNER ? round($pendingRevenue, 2) : 0.0,
                'tourist_tax_month' => $this->role === HdGiteManager::ROLE_OWNER ? round($touristTaxMonth, 2) : 0.0,
                'active_deposits_total' => $this->role === HdGiteManager::ROLE_OWNER ? round($activeDepositsTotal, 2) : 0.0,
                'active_deposits_count' => $this->role === HdGiteManager::ROLE_OWNER ? $activeDepositsCount : 0,
                'pending_count' => count($pendingReservations),
                'confirmed_upcoming_count' => $upcomingCount,
                'arrivals_today_count' => count($arrivalsToday),
                'departures_today_count' => count($departuresToday),
            ),
            'arrivals_today' => $arrivalsToday,
            'departures_today' => $departuresToday,
            'arrivals_tomorrow' => $arrivalsTomorrow,
            'pending_reservations' => $pendingReservations,
            'deposits_action_needed' => $depositsActionNeeded,
            'lodgings' => $this->formatLodgings($lodgings),
            'latest_reservation_id' => $latestResId,
            'latest_pending_id' => $latestPendingId,
        ));
    }

    private function actionLodgings()
    {
        $lodgings = HdGiteService::getLodgings(false);
        $this->respond(array(
            'ok' => true,
            'role' => $this->role,
            'lodgings' => $this->formatLodgings($lodgings),
        ));
    }

    private function actionCalendar()
    {
        HdGiteService::purgeExpiredHolds();

        $month = trim((string) Tools::getValue('month', date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }
        $lodgingId = (int) Tools::getValue('id_lodging', 0);

        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        $reservations = $this->fetchEnrichedReservations($lodgingId > 0 ? $lodgingId : null, $monthStart, $monthEnd, false);
        $lodgings = HdGiteService::getLodgings(false);

        $this->respond(array(
            'ok' => true,
            'role' => $this->role,
            'month' => $month,
            'month_start' => $monthStart,
            'month_end' => $monthEnd,
            'id_lodging' => $lodgingId,
            'lodgings' => $this->formatLodgings($lodgings),
            'reservations' => $reservations,
        ));
    }

    private function actionReservations()
    {
        HdGiteService::purgeExpiredHolds();

        $statusFilter = trim((string) Tools::getValue('status', 'all'));
        $lodgingId = (int) Tools::getValue('id_lodging', 0);
        $query = trim((string) Tools::getValue('q', ''));
        $includeCancelled = ($statusFilter === 'all' || $statusFilter === 'cancelled' || $query !== '');

        $rows = $this->fetchEnrichedReservations($lodgingId > 0 ? $lodgingId : null, null, null, $includeCancelled);
        $filtered = array();
        $qLower = function_exists('mb_strtolower') ? mb_strtolower($query, 'UTF-8') : strtolower($query);

        foreach ($rows as $r) {
            if ($statusFilter === 'deposit_pending') {
                if ((string) $r['deposit_status'] !== HdGiteService::DEPOSIT_STATUS_PENDING || (float) $r['deposit_amount'] <= 0 || $r['status'] === HdGiteService::STATUS_CANCELLED) {
                    continue;
                }
            } elseif ($statusFilter === 'deposit_received') {
                if ((string) $r['deposit_status'] !== HdGiteService::DEPOSIT_STATUS_RECEIVED) {
                    continue;
                }
            } elseif ($statusFilter !== '' && $statusFilter !== 'all') {
                if ((string) $r['status'] !== $statusFilter) {
                    continue;
                }
            }

            if ($qLower !== '') {
                $hay = strtolower(
                    $r['guest_name'] . ' ' . $r['guest_email'] . ' ' . $r['guest_phone'] . ' '
                    . $r['lodging_name'] . ' ' . $r['order_reference'] . ' #' . $r['id_reservation']
                    . ' #' . $r['id_order'] . ' ' . $r['notes']
                );
                if (strpos($hay, $qLower) === false) {
                    continue;
                }
            }

            $filtered[] = $r;
        }

        // Most relevant order: upcoming/recent check_in descending
        usort($filtered, function ($a, $b) {
            return strcmp($b['check_in'], $a['check_in']) ?: ($b['id_reservation'] - $a['id_reservation']);
        });

        $this->respond(array(
            'ok' => true,
            'role' => $this->role,
            'count' => count($filtered),
            'reservations' => array_slice($filtered, 0, 300),
        ));
    }

    private function actionReservationDetail()
    {
        HdGiteService::purgeExpiredHolds();
        $id = (int) Tools::getValue('id_reservation', 0);
        if ($id <= 0) {
            $this->respond(array('ok' => false, 'error' => 'bad_request', 'message' => 'id_reservation manquant.'), 400);
        }

        $row = HdGiteService::getReservationById($id);
        if ($row === null) {
            $this->respond(array('ok' => false, 'error' => 'not_found', 'message' => 'Réservation introuvable.'), 404);
        }

        $this->respond(array(
            'ok' => true,
            'role' => $this->role,
            'reservation' => $this->formatReservation($row),
        ));
    }

    private function actionRates()
    {
        $lodgings = HdGiteService::getLodgings(false);
        $seasons = HdGiteService::getSeasons(null, false);
        $extras = HdGiteService::getExtras(null, false);
        $cfg = HdGiteService::getGlobalConfig();

        $lodgingNames = array(0 => 'Tous les gîtes');
        foreach ($lodgings as $l) {
            $lodgingNames[(int) $l['id_lodging']] = (string) $l['name'];
        }

        $seasonsOut = array();
        foreach ($seasons as $s) {
            $lid = (int) $s['id_lodging'];
            $seasonsOut[] = array(
                'id_season' => (int) $s['id_season'],
                'id_lodging' => $lid,
                'lodging_label' => isset($lodgingNames[$lid]) ? $lodgingNames[$lid] : ('Gîte #' . $lid),
                'name' => (string) $s['name'],
                'date_start' => (string) $s['date_start'],
                'date_end' => (string) $s['date_end'],
                'price_per_night' => (float) $s['price_per_night'],
                'weekend_price' => $s['weekend_price'] !== null ? (float) $s['weekend_price'] : null,
                'min_nights' => (int) $s['min_nights'],
                'priority' => (int) $s['priority'],
                'active' => (int) $s['active'] === 1,
            );
        }

        $extrasOut = array();
        foreach ($extras as $ex) {
            $lid = (int) $ex['id_lodging'];
            $extrasOut[] = array(
                'id_extra' => (int) $ex['id_extra'],
                'id_lodging' => $lid,
                'lodging_label' => isset($lodgingNames[$lid]) ? $lodgingNames[$lid] : ('Gîte #' . $lid),
                'name' => (string) $ex['name'],
                'description' => (string) $ex['description'],
                'price' => (float) $ex['price'],
                'pricing_type' => (string) $ex['pricing_type'],
                'pricing_label' => HdGiteService::getPricingTypeLabel((string) $ex['pricing_type']),
                'active' => (int) $ex['active'] === 1,
            );
        }

        $this->respond(array(
            'ok' => true,
            'role' => $this->role,
            'lodgings' => $this->formatLodgings($lodgings),
            'seasons' => $seasonsOut,
            'extras' => $extrasOut,
            'config' => array(
                'hold_minutes' => (int) $cfg['hold_minutes'],
                'pending_timeout_hours' => (int) $cfg['pending_timeout_hours'],
                'pending_auto_cancel_order' => (int) $cfg['pending_auto_cancel_order'] === 1,
                'deposit_auto_request_days' => (int) $cfg['deposit_auto_request_days'],
            ),
        ));
    }

    /* =========================================================================
     * WRITE ACTIONS (OWNER ONLY)
     * ========================================================================= */

    private function actionConfirmReservation()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        if ($id <= 0 || HdGiteService::getReservationById($id) === null) {
            $this->respond(array('ok' => false, 'error' => 'not_found', 'message' => 'Réservation introuvable.'), 404);
        }
        HdGiteService::confirmReservationById($id);
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => 'Réservation #' . $id . ' confirmée.',
            'reservation' => $this->formatReservation($updated),
        ));
    }

    private function actionCancelReservation()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        if ($id <= 0 || HdGiteService::getReservationById($id) === null) {
            $this->respond(array('ok' => false, 'error' => 'not_found', 'message' => 'Réservation introuvable.'), 404);
        }
        Db::getInstance()->update(
            'hdgite_reservation',
            array(
                'status' => HdGiteService::STATUS_CANCELLED,
                'hold_expires_at' => null,
                'date_upd' => date('Y-m-d H:i:s'),
            ),
            '`id_reservation` = ' . $id,
            1,
            true
        );
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => 'Dates libérées (réservation #' . $id . ' annulée).',
            'reservation' => $this->formatReservation($updated),
        ));
    }

    private function actionSendPendingReminder()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        $res = HdGiteService::sendPendingReminder($id);
        if (empty($res['ok'])) {
            $this->respond(array(
                'ok' => false,
                'error' => 'mail_error',
                'message' => isset($res['error']) ? $res['error'] : 'Envoi impossible.',
            ), 422);
        }
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => 'Relance envoyée à ' . $res['email'] . '.',
            'reservation' => $updated ? $this->formatReservation($updated) : null,
        ));
    }

    private function actionAddManualBooking()
    {
        $input = $this->readInput();
        $lodgingId = (int) $this->getParam($input, 'id_lodging', 0);
        $checkIn = trim((string) $this->getParam($input, 'check_in', ''));
        $checkOut = trim((string) $this->getParam($input, 'check_out', ''));
        $rawStatus = trim((string) $this->getParam($input, 'status', HdGiteService::STATUS_BLOCKED));

        if ($rawStatus === HdGiteService::STATUS_CONFIRMED) {
            $status = HdGiteService::STATUS_CONFIRMED;
        } elseif ($rawStatus === HdGiteService::STATUS_PENDING) {
            $status = HdGiteService::STATUS_PENDING;
        } else {
            $status = HdGiteService::STATUS_BLOCKED;
        }

        $dtIn = DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn);
        $dtOut = DateTimeImmutable::createFromFormat('!Y-m-d', $checkOut);
        if ($lodgingId <= 0 || !$dtIn || !$dtOut || $dtOut <= $dtIn) {
            $this->respond(array('ok' => false, 'error' => 'validation', 'message' => 'Gîte ou dates invalides.'), 422);
        }

        HdGiteService::purgeExpiredHolds();
        if (HdGiteService::hasOverlap($lodgingId, $checkIn, $checkOut)) {
            $this->respond(array('ok' => false, 'error' => 'overlap', 'message' => 'Ces dates chevauchent déjà une réservation ou un blocage.'), 409);
        }

        $adults = max(1, (int) $this->getParam($input, 'adults', 2));
        $children = max(0, (int) $this->getParam($input, 'children', 0));
        $nights = (int) $dtIn->diff($dtOut)->format('%a');

        $nightsTotal = 0.0;
        $cleaningFee = 0.0;
        $touristTax = 0.0;
        $totalPrice = 0.0;
        $depAmount = 0.0;
        $depMode = HdGiteService::DEPOSIT_MODE_NONE;
        $depStatus = HdGiteService::DEPOSIT_STATUS_NONE;

        if ($status === HdGiteService::STATUS_CONFIRMED || $status === HdGiteService::STATUS_PENDING) {
            $quote = HdGiteService::calculateQuote($lodgingId, $checkIn, $checkOut, $adults, $children, array());
            if (!empty($quote['ok'])) {
                $nightsTotal = (float) $quote['nights_total'];
                $cleaningFee = (float) $quote['cleaning_fee'];
                $touristTax = (float) $quote['tourist_tax'];
                $totalPrice = (float) $quote['total_price'];
                $depAmount = isset($quote['deposit_amount']) ? (float) $quote['deposit_amount'] : 0.0;
                $depMode = isset($quote['deposit_mode']) ? (string) $quote['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
                if ($depAmount > 0 && $depMode !== HdGiteService::DEPOSIT_MODE_NONE) {
                    $depStatus = HdGiteService::DEPOSIT_STATUS_PENDING;
                }
            }
        }

        $holdExpiresAt = null;
        if ($status === HdGiteService::STATUS_PENDING) {
            $gCfg = HdGiteService::getGlobalConfig();
            if ((int) $gCfg['pending_timeout_hours'] > 0) {
                $holdExpiresAt = date('Y-m-d H:i:s', strtotime('+' . (int) $gCfg['pending_timeout_hours'] . ' hours'));
            }
        }

        $now = date('Y-m-d H:i:s');
        $guestName = trim((string) $this->getParam($input, 'guest_name', ''));
        $db = Db::getInstance();
        $ok = $db->insert('hdgite_reservation', array(
            'id_lodging' => $lodgingId,
            'id_cart' => null,
            'id_order' => null,
            'id_customer' => null,
            'check_in' => pSQL($checkIn),
            'check_out' => pSQL($checkOut),
            'adults' => $adults,
            'children' => $children,
            'nights' => $nights,
            'nights_total' => $nightsTotal,
            'cleaning_fee' => $cleaningFee,
            'tourist_tax' => $touristTax,
            'extras_total' => 0.00,
            'extras_json' => '[]',
            'total_price' => $totalPrice,
            'deposit_amount' => $depAmount,
            'deposit_mode' => pSQL($depMode),
            'deposit_status' => pSQL($depStatus),
            'status' => pSQL($status),
            'hold_expires_at' => $holdExpiresAt !== null ? pSQL($holdExpiresAt) : null,
            'reminder_count' => 0,
            'last_reminder_at' => null,
            'guest_name' => pSQL($guestName ?: ($status === HdGiteService::STATUS_BLOCKED ? 'Dates bloquées' : 'Réservation téléphone')),
            'guest_email' => pSQL(trim((string) $this->getParam($input, 'guest_email', ''))),
            'guest_phone' => pSQL(trim((string) $this->getParam($input, 'guest_phone', ''))),
            'notes' => pSQL(trim((string) $this->getParam($input, 'notes', ''))),
            'date_add' => pSQL($now),
            'date_upd' => pSQL($now),
        ), true);

        if (!$ok) {
            $this->respond(array('ok' => false, 'error' => 'db', 'message' => 'Impossible d’enregistrer la réservation.'), 500);
        }

        $newId = (int) $db->Insert_ID();
        $created = HdGiteService::getReservationById($newId);

        $this->respond(array(
            'ok' => true,
            'message' => $status === HdGiteService::STATUS_BLOCKED ? 'Dates bloquées sur le calendrier.' : 'Réservation enregistrée.',
            'reservation' => $created ? $this->formatReservation($created) : null,
        ));
    }

    private function actionSendDepositRequest()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        $res = HdGiteService::sendDepositRequest($id);
        if (empty($res['ok'])) {
            $this->respond(array(
                'ok' => false,
                'error' => 'deposit_error',
                'message' => isset($res['error']) ? $res['error'] : 'Envoi impossible.',
            ), 422);
        }
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => 'Demande de caution envoyée à ' . $res['email'] . '.',
            'reservation' => $updated ? $this->formatReservation($updated) : null,
        ));
    }

    private function actionMarkDepositReceived()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        $ref = trim((string) $this->getParam($input, 'deposit_reference', ''));
        if ($id <= 0 || HdGiteService::getReservationById($id) === null) {
            $this->respond(array('ok' => false, 'error' => 'not_found', 'message' => 'Réservation introuvable.'), 404);
        }
        HdGiteService::markDepositReceived($id, $ref);
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => 'Caution enregistrée comme reçue.',
            'reservation' => $this->formatReservation($updated),
        ));
    }

    private function actionMarkDepositReturned()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        $sendEmail = (int) $this->getParam($input, 'send_email', 1) === 1;
        $res = HdGiteService::markDepositReturned($id, $sendEmail);
        if (empty($res['ok'])) {
            $this->respond(array('ok' => false, 'error' => 'deposit_error', 'message' => $res['error']), 422);
        }
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => !empty($res['mail_sent']) ? 'Caution restituée (e-mail de confirmation envoyé).' : 'Caution marquée comme restituée.',
            'reservation' => $updated ? $this->formatReservation($updated) : null,
        ));
    }

    private function actionMarkDepositRetained()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        $amount = (float) str_replace(',', '.', (string) $this->getParam($input, 'amount', '0'));
        $notes = trim((string) $this->getParam($input, 'notes', ''));
        if ($amount <= 0) {
            $this->respond(array('ok' => false, 'error' => 'validation', 'message' => 'Montant retenu invalide.'), 422);
        }
        $res = HdGiteService::markDepositRetained($id, $amount, $notes);
        if (empty($res['ok'])) {
            $this->respond(array('ok' => false, 'error' => 'deposit_error', 'message' => $res['error']), 422);
        }
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => 'Retenue de ' . number_format((float) $res['retained_amount'], 2, ',', ' ') . ' € enregistrée.',
            'reservation' => $updated ? $this->formatReservation($updated) : null,
        ));
    }

    private function actionUpdateNotes()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_reservation', 0);
        $notes = trim((string) $this->getParam($input, 'notes', ''));
        if ($id <= 0 || HdGiteService::getReservationById($id) === null) {
            $this->respond(array('ok' => false, 'error' => 'not_found', 'message' => 'Réservation introuvable.'), 404);
        }
        Db::getInstance()->update(
            'hdgite_reservation',
            array('notes' => pSQL($notes), 'date_upd' => date('Y-m-d H:i:s')),
            '`id_reservation` = ' . $id,
            1,
            true
        );
        $updated = HdGiteService::getReservationById($id);
        $this->respond(array(
            'ok' => true,
            'message' => 'Notes mises à jour.',
            'reservation' => $this->formatReservation($updated),
        ));
    }

    private function actionToggleLodging()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_lodging', 0);
        if ($id <= 0) {
            $this->respond(array('ok' => false, 'error' => 'bad_request', 'message' => 'id_lodging manquant.'), 400);
        }
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'hdgite_lodging` SET `active` = IF(`active`=1,0,1) WHERE `id_lodging` = ' . $id);
        $this->respond(array('ok' => true, 'message' => 'Statut du gîte mis à jour.'));
    }

    private function actionUpdateLodgingRates()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_lodging', 0);
        $lodging = HdGiteService::getLodging($id);
        if ($lodging === null) {
            $this->respond(array('ok' => false, 'error' => 'not_found', 'message' => 'Gîte introuvable.'), 404);
        }

        $basePrice = round(max(1.0, (float) str_replace(',', '.', (string) $this->getParam($input, 'base_price', $lodging['base_price']))), 2);
        $weekendPrice = round(max(0.0, (float) str_replace(',', '.', (string) $this->getParam($input, 'weekend_price', $lodging['weekend_price']))), 2);
        $cleaningFee = round(max(0.0, (float) str_replace(',', '.', (string) $this->getParam($input, 'cleaning_fee', $lodging['cleaning_fee']))), 2);
        $touristTax = round(max(0.0, (float) str_replace(',', '.', (string) $this->getParam($input, 'tourist_tax', $lodging['tourist_tax']))), 2);
        $minNights = max(1, (int) $this->getParam($input, 'min_nights', $lodging['min_nights']));

        Db::getInstance()->update(
            'hdgite_lodging',
            array(
                'base_price' => $basePrice,
                'weekend_price' => $weekendPrice,
                'cleaning_fee' => $cleaningFee,
                'tourist_tax' => $touristTax,
                'min_nights' => $minNights,
            ),
            '`id_lodging` = ' . $id
        );

        if ((int) $lodging['id_product'] > 0) {
            $p = new Product((int) $lodging['id_product']);
            if (Validate::isLoadedObject($p)) {
                $p->price = $basePrice;
                $p->update();
            }
        }

        $this->respond(array('ok' => true, 'message' => 'Tarifs du gîte mis à jour.'));
    }

    private function actionToggleSeason()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_season', 0);
        if ($id <= 0) {
            $this->respond(array('ok' => false, 'error' => 'bad_request', 'message' => 'id_season manquant.'), 400);
        }
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'hdgite_season` SET `active` = IF(`active`=1,0,1) WHERE `id_season` = ' . $id);
        $this->respond(array('ok' => true, 'message' => 'Statut de la saison mis à jour.'));
    }

    private function actionToggleExtra()
    {
        $input = $this->readInput();
        $id = (int) $this->getParam($input, 'id_extra', 0);
        if ($id <= 0) {
            $this->respond(array('ok' => false, 'error' => 'bad_request', 'message' => 'id_extra manquant.'), 400);
        }
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'hdgite_extra` SET `active` = IF(`active`=1,0,1) WHERE `id_extra` = ' . $id);
        $this->respond(array('ok' => true, 'message' => 'Statut de l’option mis à jour.'));
    }

    /* =========================================================================
     * SERIALIZATION & ROLE-BASED FILTERING
     * ========================================================================= */

    private function fetchEnrichedReservations($lodgingId = null, $fromDate = null, $toDate = null, $includeCancelled = true)
    {
        $conds = array();
        if ($lodgingId !== null && (int) $lodgingId > 0) {
            $conds[] = 'r.`id_lodging` = ' . (int) $lodgingId;
        }
        if (!$includeCancelled) {
            $conds[] = 'r.`status` != "' . pSQL(HdGiteService::STATUS_CANCELLED) . '"';
        }
        if ($fromDate !== null) {
            $conds[] = 'r.`check_out` >= "' . pSQL($fromDate) . '"';
        }
        if ($toDate !== null) {
            $conds[] = 'r.`check_in` <= "' . pSQL($toDate) . '"';
        }
        $where = count($conds) ? ('WHERE ' . implode(' AND ', $conds)) : '';

        $rows = Db::getInstance()->executeS(
            'SELECT r.*,
                    l.`name` AS `lodging_name`,
                    l.`checkin_time`,
                    l.`checkout_time`,
                    l.`deposit_external_url`,
                    l.`deposit_instructions`,
                    o.`reference` AS `order_reference`,
                    o.`payment` AS `order_payment`,
                    osl.`name` AS `order_state_name`,
                    os.`color` AS `order_state_color`
             FROM `' . _DB_PREFIX_ . 'hdgite_reservation` r
             LEFT JOIN `' . _DB_PREFIX_ . 'hdgite_lodging` l ON l.`id_lodging` = r.`id_lodging`
             LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = r.`id_order`
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state` os ON os.`id_order_state` = o.`current_state`
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . (int) $this->idLang . '
             ' . $where . '
             ORDER BY r.`check_in` ASC, r.`id_reservation` DESC
             LIMIT 500',
            true,
            false
        );

        $out = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $out[] = $this->formatReservation($row);
            }
        }
        return $out;
    }

    private function formatReservation(array $r)
    {
        $isOwner = ($this->role === HdGiteManager::ROLE_OWNER);
        $extrasRaw = isset($r['extras']) && is_array($r['extras'])
            ? $r['extras']
            : (!empty($r['extras_json']) ? json_decode((string) $r['extras_json'], true) : array());
        $extras = array();
        if (is_array($extrasRaw)) {
            foreach ($extrasRaw as $ex) {
                $extras[] = array(
                    'id_extra' => (int) (isset($ex['id_extra']) ? $ex['id_extra'] : 0),
                    'name' => (string) (isset($ex['name']) ? $ex['name'] : ''),
                    'total' => $isOwner ? round((float) (isset($ex['total']) ? $ex['total'] : 0), 2) : 0.0,
                );
            }
        }

        $orderRef = isset($r['order_reference']) ? (string) $r['order_reference'] : '';
        $orderPayment = isset($r['order_payment']) ? (string) $r['order_payment'] : '';
        $orderStateName = isset($r['order_state_name']) ? (string) $r['order_state_name'] : '';
        $orderStateColor = isset($r['order_state_color']) ? (string) $r['order_state_color'] : '';

        if ($orderRef === '' && !empty($r['id_order'])) {
            $order = new Order((int) $r['id_order']);
            if (Validate::isLoadedObject($order)) {
                $orderRef = (string) $order->reference;
                $orderPayment = (string) $order->payment;
                $st = new OrderState((int) $order->current_state, $this->idLang);
                if (Validate::isLoadedObject($st)) {
                    $orderStateName = (string) $st->name;
                    $orderStateColor = (string) $st->color;
                }
            }
        }

        $depMode = isset($r['deposit_mode']) ? (string) $r['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
        $depStatus = isset($r['deposit_status']) ? (string) $r['deposit_status'] : HdGiteService::DEPOSIT_STATUS_NONE;

        return array(
            'id_reservation' => (int) $r['id_reservation'],
            'id_lodging' => (int) $r['id_lodging'],
            'lodging_name' => (string) (isset($r['lodging_name']) ? $r['lodging_name'] : ''),
            'id_order' => !empty($r['id_order']) ? (int) $r['id_order'] : 0,
            'order_reference' => $orderRef,
            'order_payment' => $isOwner ? $orderPayment : '',
            'order_state_name' => $isOwner ? $orderStateName : '',
            'order_state_color' => $orderStateColor,
            'check_in' => (string) $r['check_in'],
            'check_out' => (string) $r['check_out'],
            'checkin_time' => (string) (isset($r['checkin_time']) ? $r['checkin_time'] : '16h00'),
            'checkout_time' => (string) (isset($r['checkout_time']) ? $r['checkout_time'] : '10h00'),
            'nights' => (int) $r['nights'],
            'adults' => (int) $r['adults'],
            'children' => (int) $r['children'],
            'nights_total' => $isOwner ? round((float) $r['nights_total'], 2) : 0.0,
            'cleaning_fee' => $isOwner ? round((float) $r['cleaning_fee'], 2) : 0.0,
            'tourist_tax' => $isOwner ? round((float) $r['tourist_tax'], 2) : 0.0,
            'extras_total' => $isOwner ? round((float) $r['extras_total'], 2) : 0.0,
            'extras' => $extras,
            'total_price' => $isOwner ? round((float) $r['total_price'], 2) : 0.0,
            'status' => (string) $r['status'],
            'status_label' => HdGiteService::getStatusLabel((string) $r['status']),
            'hold_expires_at' => !empty($r['hold_expires_at']) ? (string) $r['hold_expires_at'] : null,
            'reminder_count' => isset($r['reminder_count']) ? (int) $r['reminder_count'] : 0,
            'last_reminder_at' => !empty($r['last_reminder_at']) ? (string) $r['last_reminder_at'] : null,
            'deposit_amount' => $isOwner && isset($r['deposit_amount']) ? round((float) $r['deposit_amount'], 2) : 0.0,
            'deposit_mode' => $isOwner ? $depMode : HdGiteService::DEPOSIT_MODE_NONE,
            'deposit_mode_label' => $isOwner ? HdGiteService::getDepositModeLabel($depMode, true) : '',
            'deposit_status' => $isOwner ? $depStatus : HdGiteService::DEPOSIT_STATUS_NONE,
            'deposit_status_label' => $isOwner ? HdGiteService::getDepositStatusLabel($depStatus) : '',
            'deposit_reference' => $isOwner && isset($r['deposit_reference']) ? (string) $r['deposit_reference'] : '',
            'deposit_retained_amount' => $isOwner && isset($r['deposit_retained_amount']) ? round((float) $r['deposit_retained_amount'], 2) : 0.0,
            'deposit_notes' => $isOwner && isset($r['deposit_notes']) ? (string) $r['deposit_notes'] : '',
            'deposit_requested_at' => $isOwner && !empty($r['deposit_requested_at']) ? (string) $r['deposit_requested_at'] : null,
            'deposit_updated_at' => $isOwner && !empty($r['deposit_updated_at']) ? (string) $r['deposit_updated_at'] : null,
            'guest_name' => (string) (isset($r['guest_name']) ? $r['guest_name'] : ''),
            'guest_email' => $isOwner ? (string) (isset($r['guest_email']) ? $r['guest_email'] : '') : '',
            'guest_phone' => (string) (isset($r['guest_phone']) ? $r['guest_phone'] : ''),
            'notes' => (string) (isset($r['notes']) ? $r['notes'] : ''),
            'date_add' => (string) $r['date_add'],
        );
    }

    private function formatLodgings(array $lodgings)
    {
        $isOwner = ($this->role === HdGiteManager::ROLE_OWNER);
        $out = array();
        foreach ($lodgings as $l) {
            $dm = isset($l['deposit_mode']) ? (string) $l['deposit_mode'] : HdGiteService::DEPOSIT_MODE_NONE;
            $out[] = array(
                'id_lodging' => (int) $l['id_lodging'],
                'name' => (string) $l['name'],
                'location' => (string) $l['location'],
                'active' => (int) $l['active'] === 1,
                'max_guests' => (int) $l['max_guests'],
                'max_adults' => (int) $l['max_adults'],
                'max_children' => (int) $l['max_children'],
                'min_nights' => (int) $l['min_nights'],
                'checkin_time' => (string) $l['checkin_time'],
                'checkout_time' => (string) $l['checkout_time'],
                'base_price' => $isOwner ? round((float) $l['base_price'], 2) : 0.0,
                'weekend_price' => $isOwner ? round((float) $l['weekend_price'], 2) : 0.0,
                'cleaning_fee' => $isOwner ? round((float) $l['cleaning_fee'], 2) : 0.0,
                'tourist_tax' => $isOwner ? round((float) $l['tourist_tax'], 2) : 0.0,
                'deposit_amount' => $isOwner && isset($l['deposit_amount']) ? round((float) $l['deposit_amount'], 2) : 0.0,
                'deposit_mode' => $isOwner ? $dm : HdGiteService::DEPOSIT_MODE_NONE,
                'deposit_mode_label' => $isOwner ? HdGiteService::getDepositModeLabel($dm, true) : '',
            );
        }
        return $out;
    }

    private function respond(array $payload, $statusCode = 200)
    {
        http_response_code((int) $statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
