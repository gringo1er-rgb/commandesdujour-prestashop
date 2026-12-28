<?php
/**
 * Contrôleur front = endpoint REST JSON pour l'app Android.
 * URL : /index.php?fc=module&module=commandesdujour&controller=api&action=<action>
 * Auth : en-tête « X-Api-Token » (ou paramètre « apitoken »).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class CommandesDuJourApiModuleFrontController extends ModuleFrontController
{
    /** @var int */
    private $idLang;

    public function postProcess()
    {
        // Garantit un corps de réponse JSON strict, quel que soit le php.ini du serveur.
        ini_set('display_errors', '0');
        try {
            $this->idLang = (int) Configuration::get('PS_LANG_DEFAULT');
            $this->route();
        } catch (Exception $e) {
            $this->respond(['ok' => false, 'error' => 'server', 'message' => $e->getMessage()], 500);
        } catch (Throwable $t) {
            $this->respond(['ok' => false, 'error' => 'server', 'message' => get_class($t) . ': ' . $t->getMessage()], 500);
        }
    }

    private function route()
    {
        $action = (string) Tools::getValue('action', 'ping');

        if ($action !== 'ping') {
            $this->authenticate();
        }

        switch ($action) {
            case 'ping':
                $this->actionPing();
                break;
            case 'orders':
                $this->actionOrders();
                break;
            case 'customers':
                $this->actionCustomers();
                break;
            case 'order':
                $this->actionOrderDetail();
                break;
            case 'statuses':
                $this->actionStatuses();
                break;
            case 'setstatus':
                $this->actionSetStatus();
                break;
            case 'search':
                $this->actionSearch();
                break;
            case 'invoice':
                $this->actionInvoice();
                break;
            default:
                $this->respond(['ok' => false, 'error' => 'bad_request', 'message' => 'Action inconnue : ' . $action], 400);
        }
    }

    private function authenticate()
    {
        if (!CommandesDuJour::apiEnabled()) {
            $this->respond(['ok' => false, 'error' => 'disabled', 'message' => 'API désactivée depuis la boutique.'], 403);
        }

        $token = '';
        if (isset($_SERVER['HTTP_X_API_TOKEN'])) {
            $token = (string) $_SERVER['HTTP_X_API_TOKEN'];
        }
        if ($token === '') {
            $token = (string) Tools::getValue('apitoken', '');
        }

        if (!CommandesDuJour::checkToken($token)) {
            $this->respond(['ok' => false, 'error' => 'unauthorized', 'message' => 'Token API invalide ou manquant.'], 401);
        }
    }

    // ------------------------------------------------------------------
    // Actions
    // ------------------------------------------------------------------

    private function actionPing()
    {
        $this->respond([
            'ok' => true,
            'data' => [
                'shop_name' => Configuration::get('PS_SHOP_NAME'),
                'ps_version' => _PS_VERSION_,
                'module_version' => $this->module->version,
                'today' => date('Y-m-d'),
                'now' => date('Y-m-d H:i:s'),
                'timezone' => date_default_timezone_get(),
                'currency' => Currency::getCurrencyInstance((int) Configuration::get('PS_CURRENCY_DEFAULT'))->iso_code,
            ],
        ]);
    }

    private function actionOrders()
    {
        list($from, $to) = $this->dayRange();

        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`date_add`, o.`payment`,
                    o.`total_paid`, o.`total_products_wt`, o.`total_shipping_tax_incl`, o.`total_discounts_tax_incl`,
                    o.`current_state`, o.`id_customer`, o.`id_currency`, o.`note`,
                    c.`firstname`, c.`lastname`, c.`email`,
                    a.`phone` AS addr_phone, a.`phone_mobile` AS addr_phone_mobile,
                    osl.`name` AS state_name, os.`color` AS state_color,
                    cu.`iso_code`,
                    a.`city`, a.`postcode`
             FROM `' . _DB_PREFIX_ . 'orders` o
             LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = o.`id_customer`
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . $this->idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state` os ON os.`id_order_state` = o.`current_state`
             LEFT JOIN `' . _DB_PREFIX_ . 'currency` cu ON cu.`id_currency` = o.`id_currency`
             LEFT JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = o.`id_address_delivery`
             WHERE o.`date_add` BETWEEN \'' . pSQL($from) . '\' AND \'' . pSQL($to) . '\'
             ORDER BY o.`date_add` DESC
             LIMIT 500'
        );

        $orders = [];
        foreach ((array) $rows as $r) {
            $orders[] = [
                'id_order' => (int) $r['id_order'],
                'reference' => (string) $r['reference'],
                'date_add' => (string) $r['date_add'],
                'payment' => (string) $r['payment'],
                'total_paid' => (float) $r['total_paid'],
                'total_products' => (float) $r['total_products_wt'],
                'total_shipping' => (float) $r['total_shipping_tax_incl'],
                'total_discount' => (float) $r['total_discounts_tax_incl'],
                'currency' => (string) $r['iso_code'],
                'id_state' => (int) $r['current_state'],
                'state_name' => (string) $r['state_name'],
                'state_color' => (string) $r['state_color'],
                'id_customer' => (int) $r['id_customer'],
                'customer_firstname' => (string) $r['firstname'],
                'customer_lastname' => (string) $r['lastname'],
                'customer_email' => (string) $r['email'],
                'customer_phone' => (string) $r['addr_phone'],
                'customer_phone_mobile' => (string) $r['addr_phone_mobile'],
                'city' => (string) $r['city'],
                'postcode' => (string) $r['postcode'],
                'note' => (string) $r['note'],
            ];
        }

        // Total TTC réellement payé : commandes du jour dont le statut courant est « payé » (os.paid = 1),
        // ce qui exclut annulées, impayées et en erreur de paiement.
        $sumRows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT cu.`iso_code`, SUM(o.`total_paid`) AS s
             FROM `' . _DB_PREFIX_ . 'orders` o
             INNER JOIN `' . _DB_PREFIX_ . 'order_state` os ON os.`id_order_state` = o.`current_state` AND os.`paid` = 1
             LEFT JOIN `' . _DB_PREFIX_ . 'currency` cu ON cu.`id_currency` = o.`id_currency`
             WHERE o.`date_add` BETWEEN \'' . pSQL($from) . '\' AND \'' . pSQL($to) . '\'
             GROUP BY cu.`iso_code`'
        );
        $paidByCurrency = [];
        foreach ((array) $sumRows as $s) {
            $paidByCurrency[(string) $s['iso_code']] = round((float) $s['s'], 2);
        }

        // Total du mois de la journée consultée (mêmes règles « payé »).
        $monthStart = substr($from, 0, 8) . '01 00:00:00';
        $monthEnd = date('Y-m-t', strtotime(substr($from, 0, 10))) . ' 23:59:59';
        $monthSumRows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT cu.`iso_code`, SUM(o.`total_paid`) AS s
             FROM `' . _DB_PREFIX_ . 'orders` o
             INNER JOIN `' . _DB_PREFIX_ . 'order_state` os ON os.`id_order_state` = o.`current_state` AND os.`paid` = 1
             LEFT JOIN `' . _DB_PREFIX_ . 'currency` cu ON cu.`id_currency` = o.`id_currency`
             WHERE o.`date_add` BETWEEN \'' . pSQL($monthStart) . '\' AND \'' . pSQL($monthEnd) . '\'
             GROUP BY cu.`iso_code`'
        );
        $monthPaidByCurrency = [];
        foreach ((array) $monthSumRows as $s) {
            $monthPaidByCurrency[(string) $s['iso_code']] = round((float) $s['s'], 2);
        }

        $this->respond([
            'ok' => true,
            'date' => substr($from, 0, 10),
            'month' => substr($from, 0, 7),
            'count' => count($orders),
            'paid_total' => count($paidByCurrency) === 1 ? (float) reset($paidByCurrency) : 0.0,
            'paid_currency' => count($paidByCurrency) === 1 ? (string) array_key_first($paidByCurrency) : '',
            'paid_by_currency' => $paidByCurrency,
            'month_paid_total' => count($monthPaidByCurrency) === 1 ? (float) reset($monthPaidByCurrency) : 0.0,
            'month_paid_currency' => count($monthPaidByCurrency) === 1 ? (string) array_key_first($monthPaidByCurrency) : '',
            'month_paid_by_currency' => $monthPaidByCurrency,
            'orders' => $orders,
        ]);
    }

    private function actionCustomers()
    {
        list($from, $to) = $this->dayRange();

        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT c.`id_customer`, c.`firstname`, c.`lastname`, c.`email`,
                    a.`phone`, a.`phone_mobile`,
                    c.`date_add`, c.`newsletter`, c.`id_gender`,
                    gl.`name` AS gender_name,
                    a.`city`, a.`postcode`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` o WHERE o.`id_customer` = c.`id_customer`) AS nb_orders,
                    (SELECT IFNULL(SUM(o.`total_paid`), 0) FROM `' . _DB_PREFIX_ . 'orders` o WHERE o.`id_customer` = c.`id_customer`) AS total_spent
             FROM `' . _DB_PREFIX_ . 'customer` c
             LEFT JOIN `' . _DB_PREFIX_ . 'gender_lang` gl ON gl.`id_gender` = c.`id_gender` AND gl.`id_lang` = ' . $this->idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = (
                 SELECT MIN(a2.`id_address`) FROM `' . _DB_PREFIX_ . 'address` a2 WHERE a2.`id_customer` = c.`id_customer`
             )
             WHERE c.`is_guest` = 0 AND c.`date_add` BETWEEN \'' . pSQL($from) . '\' AND \'' . pSQL($to) . '\'
             ORDER BY c.`date_add` DESC
             LIMIT 500'
        );

        $customers = [];
        foreach ((array) $rows as $r) {
            $customers[] = [
                'id_customer' => (int) $r['id_customer'],
                'gender' => (string) $r['gender_name'],
                'firstname' => (string) $r['firstname'],
                'lastname' => (string) $r['lastname'],
                'email' => (string) $r['email'],
                'phone' => (string) $r['phone'],
                'phone_mobile' => (string) $r['phone_mobile'],
                'city' => (string) $r['city'],
                'postcode' => (string) $r['postcode'],
                'date_add' => (string) $r['date_add'],
                'newsletter' => (bool) $r['newsletter'],
                'nb_orders' => (int) $r['nb_orders'],
                'total_spent' => (float) $r['total_spent'],
            ];
        }

        $this->respond(['ok' => true, 'date' => substr($from, 0, 10), 'count' => count($customers), 'customers' => $customers]);
    }

    private function actionOrderDetail()
    {
        $idOrder = (int) Tools::getValue('id_order');
        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order)) {
            $this->respond(['ok' => false, 'error' => 'not_found', 'message' => 'Commande introuvable.'], 404);
        }

        $customer = new Customer((int) $order->id_customer);

        $products = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT od.`id_order_detail`, od.`product_id`, od.`product_quantity`, od.`product_price`,
                    od.`unit_price_tax_incl`, od.`total_price_tax_incl`, od.`product_reference`, od.`product_name`
             FROM `' . _DB_PREFIX_ . 'order_detail` od
             WHERE od.`id_order` = ' . (int) $order->id . '
             ORDER BY od.`id_order_detail` ASC'
        );

        $items = [];
        foreach ((array) $products as $p) {
            $items[] = [
                'id_order_detail' => (int) $p['id_order_detail'],
                'product_id' => (int) $p['product_id'],
                'name' => (string) $p['product_name'],
                'reference' => (string) $p['product_reference'],
                'quantity' => (int) $p['product_quantity'],
                'unit_price_tax_incl' => (float) $p['unit_price_tax_incl'],
                'total_price_tax_incl' => (float) $p['total_price_tax_incl'],
            ];
        }

        $history = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT oh.`date_add`, osl.`name`, os.`color`
             FROM `' . _DB_PREFIX_ . 'order_history` oh
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON osl.`id_order_state` = oh.`id_order_state` AND osl.`id_lang` = ' . $this->idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state` os ON os.`id_order_state` = oh.`id_order_state`
             WHERE oh.`id_order` = ' . (int) $order->id . '
             ORDER BY oh.`date_add` ASC'
        );

        $historyRows = [];
        foreach ((array) $history as $h) {
            $historyRows[] = [
                'date_add' => (string) $h['date_add'],
                'state_name' => (string) $h['name'],
                'state_color' => (string) $h['color'],
            ];
        }

        $currency = Currency::getCurrencyInstance((int) $order->id_currency);
        $delivery = $this->addressData((int) $order->id_address_delivery);
        $invoiceMeta = $this->invoiceMetadata($order);

        $this->respond([
            'ok' => true,
            'order' => [
                'id_order' => (int) $order->id,
                'reference' => (string) $order->reference,
                'date_add' => (string) $order->date_add,
                'payment' => (string) $order->payment,
                'current_state' => (int) $order->current_state,
                'state_name' => $this->stateName((int) $order->current_state),
                'total_paid' => (float) $order->total_paid,
                'total_products' => (float) $order->total_products_wt,
                'total_shipping' => (float) $order->total_shipping_tax_incl,
                'total_discount' => (float) $order->total_discounts_tax_incl,
                'currency' => $currency->iso_code,
                'note' => (string) $order->note,
                'carrier' => (string) $this->carrierName((int) $order->id_carrier),
                'has_invoice' => $invoiceMeta['has_invoice'],
                'invoice_number' => $invoiceMeta['invoice_number'],
                'invoice_date' => $invoiceMeta['invoice_date'],
                'customer' => Validate::isLoadedObject($customer) ? [
                    'id_customer' => (int) $customer->id,
                    'firstname' => (string) $customer->firstname,
                    'lastname' => (string) $customer->lastname,
                    'email' => (string) $customer->email,
                    'phone' => $delivery ? $delivery['phone'] : '',
                    'phone_mobile' => $delivery ? $delivery['phone_mobile'] : '',
                ] : null,
                'delivery_address' => $delivery,
                'invoice_address' => $this->addressData((int) $order->id_address_invoice),
                'products' => $items,
                'history' => $historyRows,
            ],
        ]);
    }

    private function actionStatuses()
    {
        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT osl.`id_order_state`, osl.`name`, os.`color`, os.`send_email`
             FROM `' . _DB_PREFIX_ . 'order_state` os
             INNER JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON osl.`id_order_state` = os.`id_order_state` AND osl.`id_lang` = ' . $this->idLang . '
             ORDER BY os.`id_order_state` ASC'
        );

        $statuses = [];
        foreach ((array) $rows as $r) {
            $statuses[] = [
                'id_order_state' => (int) $r['id_order_state'],
                'name' => (string) $r['name'],
                'color' => (string) $r['color'],
                'send_email' => (bool) $r['send_email'],
            ];
        }

        $this->respond(['ok' => true, 'statuses' => $statuses]);
    }

    private function actionSetStatus()
    {
        if (!Tools::isSubmit('id_order') || !Tools::isSubmit('id_order_state')) {
            $this->respond(['ok' => false, 'error' => 'bad_request', 'message' => 'id_order et id_order_state requis.'], 400);
        }

        $idOrder = (int) Tools::getValue('id_order');
        $idState = (int) Tools::getValue('id_order_state');
        $sendMail = (int) Tools::getValue('send_email', 0);

        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order)) {
            $this->respond(['ok' => false, 'error' => 'not_found', 'message' => 'Commande introuvable.'], 404);
        }
        $state = new OrderState($idState);
        if (!Validate::isLoadedObject($state)) {
            $this->respond(['ok' => false, 'error' => 'not_found', 'message' => 'Statut introuvable.'], 404);
        }

        $history = new OrderHistory();
        $history->id_order = (int) $order->id;
        $history->id_employee = 0;

        $useExistingPayments = false;
        if (!$order->hasInvoice()) {
            $useExistingPayments = true;
        }
        // En PS9, changeIdOrderState ne retourne rien : on vérifie l'état après coup.
        $history->changeIdOrderState((int) $state->id, $order, $useExistingPayments);

        $ok = $sendMail ? $history->addWithemail(true) : $history->add(true);

        $fresh = new Order((int) $order->id);
        if ((int) $fresh->current_state !== (int) $state->id || !$ok) {
            $this->respond(['ok' => false, 'error' => 'server', 'message' => 'Échec du changement de statut.'], 500);
        }

        $this->respond([
            'ok' => true,
            'id_order' => (int) $order->id,
            'id_order_state' => (int) $state->id,
            'state_name' => $this->stateName((int) $state->id),
        ]);
    }

    private function actionSearch()
    {
        $q = trim((string) Tools::getValue('q', ''));
        if (mb_strlen($q) < 2) {
            $this->respond(['ok' => false, 'error' => 'bad_request', 'message' => 'q: 2 caractères minimum.'], 400);
        }
        $like = '%' . pSQL($q) . '%';

        $orderRows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`date_add`, o.`total_paid`, o.`current_state`, o.`id_currency`,
                    osl.`name` AS state_name, os.`color` AS state_color,
                    c.`firstname`, c.`lastname`, c.`email`,
                    a.`phone`, a.`phone_mobile`
             FROM `' . _DB_PREFIX_ . 'orders` o
             LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = o.`id_customer`
             LEFT JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = o.`id_address_delivery`
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . $this->idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state` os ON os.`id_order_state` = o.`current_state`
             WHERE o.`reference` LIKE \'' . $like . '\'
                OR CONCAT(c.`firstname`, \' \', c.`lastname`) LIKE \'' . $like . '\'
                OR c.`email` LIKE \'' . $like . '\'
                OR a.`phone` LIKE \'' . $like . '\'
                OR a.`phone_mobile` LIKE \'' . $like . '\'
             ORDER BY o.`date_add` DESC
             LIMIT 50'
        );

        $orders = [];
        foreach ((array) $orderRows as $r) {
            $orders[] = [
                'id_order' => (int) $r['id_order'],
                'reference' => (string) $r['reference'],
                'date_add' => (string) $r['date_add'],
                'total_paid' => (float) $r['total_paid'],
                'currency' => (string) Currency::getCurrencyInstance((int) $r['id_currency'])->iso_code,
                'id_state' => (int) $r['current_state'],
                'state_name' => (string) $r['state_name'],
                'state_color' => (string) $r['state_color'],
                'customer_firstname' => (string) $r['firstname'],
                'customer_lastname' => (string) $r['lastname'],
                'customer_phone' => (string) $r['phone'],
                'customer_phone_mobile' => (string) $r['phone_mobile'],
                'customer_email' => (string) $r['email'],
            ];
        }

        $customerRows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT c.`id_customer`, c.`firstname`, c.`lastname`, c.`email`, c.`date_add`,
                    a.`phone`, a.`phone_mobile`
             FROM `' . _DB_PREFIX_ . 'customer` c
             LEFT JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = (
                 SELECT MIN(a2.`id_address`) FROM `' . _DB_PREFIX_ . 'address` a2 WHERE a2.`id_customer` = c.`id_customer`
             )
             WHERE c.`is_guest` = 0 AND (
                 CONCAT(c.`firstname`, \' \', c.`lastname`) LIKE \'' . $like . '\'
                 OR c.`email` LIKE \'' . $like . '\'
                 OR a.`phone` LIKE \'' . $like . '\'
                 OR a.`phone_mobile` LIKE \'' . $like . '\'
             )
             ORDER BY c.`date_add` DESC
             LIMIT 50'
        );

        $customers = [];
        foreach ((array) $customerRows as $r) {
            $customers[] = [
                'id_customer' => (int) $r['id_customer'],
                'firstname' => (string) $r['firstname'],
                'lastname' => (string) $r['lastname'],
                'email' => (string) $r['email'],
                'phone' => (string) $r['phone'],
                'phone_mobile' => (string) $r['phone_mobile'],
                'date_add' => (string) $r['date_add'],
            ];
        }

        $this->respond(['ok' => true, 'q' => $q, 'orders' => $orders, 'customers' => $customers]);
    }

    private function actionInvoice()
    {
        $idOrder = (int) Tools::getValue('id_order');
        if ($idOrder <= 0) {
            $this->respond(['ok' => false, 'error' => 'bad_request', 'message' => 'id_order requis.'], 400);
        }

        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order)) {
            $this->respond(['ok' => false, 'error' => 'not_found', 'message' => 'Commande introuvable.'], 404);
        }

        if (!$order->hasInvoice()) {
            $this->respond([
                'ok' => false,
                'error' => 'no_invoice',
                'message' => 'Aucune facture n\'est encore générée pour cette commande.',
            ], 404);
        }

        $invoices = $order->getInvoicesCollection();
        if (!$invoices || count($invoices) === 0) {
            $this->respond([
                'ok' => false,
                'error' => 'no_invoice',
                'message' => 'Aucune facture disponible pour cette commande.',
            ], 404);
        }

        $smarty = $this->context->smarty ?: Context::getContext()->smarty;
        $pdf = new PDF($invoices, PDF::TEMPLATE_INVOICE, $smarty);
        $pdfBinary = $pdf->render(false);

        if (!is_string($pdfBinary) || strncmp($pdfBinary, '%PDF', 4) !== 0) {
            $this->respond([
                'ok' => false,
                'error' => 'pdf_error',
                'message' => 'Impossible de générer le PDF de la facture.',
            ], 500);
        }

        $meta = $this->invoiceMetadata($order);
        $rawLabel = $meta['invoice_number'] !== ''
            ? $meta['invoice_number']
            : ($order->reference !== '' ? (string) $order->reference : 'commande-' . (int) $order->id);
        $safeLabel = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($rawLabel, "# \t\n\r\0\x0B"));
        $safeLabel = trim((string) $safeLabel, '-');
        if ($safeLabel === '') {
            $safeLabel = 'commande-' . (int) $order->id;
        }
        $filename = 'facture-' . $safeLabel . '.pdf';

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        http_response_code(200);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfBinary));
        header('Cache-Control: no-store');
        echo $pdfBinary;
        exit;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function invoiceMetadata(Order $order)
    {
        $hasInvoice = (bool) $order->hasInvoice();
        $invoiceNumber = '';
        $invoiceDate = '';

        if ($hasInvoice) {
            $invoices = $order->getInvoicesCollection();
            if ($invoices && count($invoices) > 0) {
                $first = $invoices->getFirst();
                if ($first instanceof OrderInvoice) {
                    if (method_exists($first, 'getInvoiceNumberFormatted')) {
                        $invoiceNumber = (string) $first->getInvoiceNumberFormatted($this->idLang, (int) $order->id_shop);
                    } elseif ((int) $first->number > 0) {
                        $invoiceNumber = sprintf('%06d', (int) $first->number);
                    }
                    $invoiceDate = (string) $first->date_add;
                }
            }
            if ($invoiceNumber === '' && (int) $order->invoice_number > 0) {
                $invoiceNumber = sprintf('%06d', (int) $order->invoice_number);
            }
        }

        return [
            'has_invoice' => $hasInvoice,
            'invoice_number' => $invoiceNumber,
            'invoice_date' => $invoiceDate,
        ];
    }

    private function dayRange()
    {
        $d = (string) Tools::getValue('date', '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4))) {
            $d = date('Y-m-d');
        }

        return [$d . ' 00:00:00', $d . ' 23:59:59'];
    }

    private function stateName($idState)
    {
        $name = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT osl.`name` FROM `' . _DB_PREFIX_ . 'order_state_lang` osl
             WHERE osl.`id_order_state` = ' . (int) $idState . ' AND osl.`id_lang` = ' . $this->idLang
        );

        return isset($name[0]['name']) ? $name[0]['name'] : '';
    }

    private function carrierName($idCarrier)
    {
        if (!$idCarrier) {
            return '';
        }
        // PS9 : carrier_lang ne contient plus que `delay` ; le nom est dans carrier (non multilingue).
        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT `name` FROM `' . _DB_PREFIX_ . 'carrier`
             WHERE `id_carrier` = ' . (int) $idCarrier
        );

        return isset($rows[0]['name']) ? (string) $rows[0]['name'] : '';
    }

    private function addressData($idAddress)
    {
        if (!$idAddress) {
            return null;
        }
        $address = new Address($idAddress);
        if (!Validate::isLoadedObject($address)) {
            return null;
        }

        return [
            'alias' => (string) $address->alias,
            'firstname' => (string) $address->firstname,
            'lastname' => (string) $address->lastname,
            'company' => (string) $address->company,
            'address1' => (string) $address->address1,
            'address2' => (string) $address->address2,
            'postcode' => (string) $address->postcode,
            'city' => (string) $address->city,
            'country' => (string) $address->country,
            'phone' => (string) $address->phone,
            'phone_mobile' => (string) $address->phone_mobile,
        ];
    }

    private function respond($data, $code = 200)
    {
        // PS9 peut émettre des notices/warnings pendant le bootstrap front : on purge
        // tout buffer résiduel pour que le corps reste du JSON strict.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
        if ($json === false) {
            $json = json_encode(['ok' => false, 'error' => 'encode', 'message' => 'Encodage JSON impossible: ' . json_last_error_msg()]);
        }

        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo $json;
        exit;
    }
}
