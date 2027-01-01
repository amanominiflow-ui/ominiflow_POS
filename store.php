<?php
/**
 * Public mobile storefront — client branding only (never platform logo).
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/storefront_db.php';
require_once __DIR__ . '/includes/variants_db.php';

ensure_online_store_schema();

$slugParam = trim((string) ($_GET['slug'] ?? ''));
$storeBiz = resolve_store_business_from_request($slugParam !== '' ? $slugParam : null);

$brand = [
    'display_name' => 'Store',
    'logo_path' => null,
    'initials' => 'ST',
    'header_color' => '#0f4c3a',
    'accent_color' => '#2563eb',
    'banner_title' => "We're online now!",
    'banner_subtitle' => 'Stay at home and shop online.',
    'banner_image' => null,
    'banner_bg_color' => '#7c3aed',
    'banner_text_color' => '#ffffff',
    'banner_2_tag' => 'Best deal,',
    'banner_2_title' => 'Start Shopping',
    'banner_2_subtitle' => 'and discover the best deals!',
    'banner_2_bg_color' => '#2563eb',
    'banner_2_text_color' => '#ffffff',
    'banner_3_tag' => 'Order',
    'banner_3_title' => 'with Ease',
    'banner_3_subtitle' => 'with Speed',
    'banner_3_bg_color' => '#028476',
    'banner_3_text_color' => '#ffffff',
    'banner_4_tag' => 'Special Offer,',
    'banner_4_title' => 'Super Savings',
    'banner_4_subtitle' => 'Get exclusive discounts today!',
    'banner_4_bg_color' => '#ea580c',
    'banner_4_text_color' => '#ffffff',
    'banner_5_tag' => 'Fresh Deals,',
    'banner_5_title' => 'Top Quality Picks',
    'banner_5_subtitle' => 'Handpicked best products for you.',
    'banner_5_bg_color' => '#0891b2',
    'banner_5_text_color' => '#ffffff',
    'banner_6_tag' => 'Fast & Reliable,',
    'banner_6_title' => 'Express Delivery',
    'banner_6_subtitle' => 'Direct to your doorstep quickly.',
    'banner_6_bg_color' => '#9333ea',
    'banner_6_text_color' => '#ffffff',
    'search_placeholder' => 'Search by item or category',
    'show_location' => true,
    'show_banner' => true,
    'show_categories' => true,
    'show_trending_items' => true,
    'trending_section_name' => 'Top Trending Items',
    'show_items' => true,
    'phone' => '',
];

if (!$storeBiz) {
    http_response_code(404);
    $pageTitle = 'Store not found';
    $storeNotFound = true;
    $published = false;
    $cartCount = 0;
    $page = 'missing';
    $currency = '₹';
    $homeUrl = $cartUrl = $checkoutUrl = '#';
    $bid = 0;
    $drawerCart = ['lines' => [], 'subtotal' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'count' => 0];
    $openCartDrawer = false;
    $openAccountDrawer = false;
    $openBuyNowSummary = false;
    $openBuyNowAddress = false;
    $hasDeliveryLoc = false;
    $buyNowCart = ['lines' => [], 'subtotal' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'count' => 0];
    $storeShopper = null;
    $storePaymentMethods = [];
    $storeRazorpayActive = false;
} else {
    $storeNotFound = false;
    $bid = (int) $storeBiz['id'];
    $brand = get_mobile_store_settings($bid);
    $storePaymentMethods = get_storefront_checkout_payment_methods($bid, $brand);
    $storeRazorpayActive = false;
    foreach ($storePaymentMethods as $pmMeta) {
        if (!empty($pmMeta['online'])) {
            $storeRazorpayActive = true;
            break;
        }
    }
    $storeSettings = get_store_settings($bid);
    $pageTitle = (string) $brand['display_name'];
    $published = (int) ($storeBiz['store_published'] ?? 1) === 1;
    $page = trim((string) ($_GET['page'] ?? 'home'));
    if (!in_array($page, ['home', 'product', 'cart', 'checkout', 'thanks', 'orders', 'order', 'invoices', 'addresses', 'profile', 'privacy', 'contact', 'about', 'terms', 'refund'], true)) {
        $page = 'home';
    }

    $flashSuccess = get_flash('success');
    $flashError = get_flash('error');
    $flashWarning = get_flash('warning');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        $isWaInvoiceAjax = $action === 'send_order_invoice_whatsapp';
        if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
            if ($isWaInvoiceAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Your session expired. Please refresh and try again.']);
                exit;
            }
            set_flash('error', 'Your session expired. Please try again.');
            redirect(public_store_url($storeBiz, $page, $_GET));
        }

        if ($action === 'send_order_invoice_whatsapp') {
            header('Content-Type: application/json; charset=utf-8');
            ignore_user_abort(true);
            @set_time_limit(60);
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $shopper = get_storefront_shopper($bid);
            if ($orderId <= 0) {
                echo json_encode(['success' => false, 'error' => 'Order not found.']);
                exit;
            }
            $orderRow = get_storefront_order_details($bid, (string) $orderId);
            if (!$orderRow) {
                echo json_encode(['success' => false, 'error' => 'Order not found.']);
                exit;
            }
            $shopperId = is_array($shopper) ? (int) ($shopper['id'] ?? 0) : 0;
            $orderCustId = (int) ($orderRow['customer_id'] ?? 0);
            if ($shopperId > 0 && $orderCustId > 0 && $shopperId !== $orderCustId) {
                echo json_encode(['success' => false, 'error' => 'Not allowed.']);
                exit;
            }
            $phone = is_array($shopper) ? trim((string) ($shopper['phone'] ?? '')) : '';
            if ($phone === '') {
                $phone = trim((string) ($orderRow['customer_phone'] ?? ''));
            }
            try {
                require_once __DIR__ . '/includes/invoice_whatsapp.php';
                $payStatus = strtolower((string) ($orderRow['payment_status'] ?? 'pending'));
                if ($payStatus === '') {
                    $payStatus = 'pending';
                }
                $res = send_order_invoice_whatsapp($bid, $orderId, $phone, [
                    'invoice_id' => (int) ($orderRow['invoice_id'] ?? 0),
                    'order_number' => (string) ($orderRow['order_number'] ?? ''),
                    'payment_status' => $payStatus,
                    'customer_phone' => $phone,
                ]);
            } catch (Throwable $e) {
                error_log('Async invoice WhatsApp: ' . $e->getMessage());
                $res = ['success' => false, 'error' => 'Could not send invoice on WhatsApp.'];
            }
            echo json_encode($res);
            exit;
        }

        if ($action === 'add_to_cart') {
            $pid = (int) ($_POST['product_id'] ?? 0);
            $qty = max(1, (int) ($_POST['qty'] ?? 1));
            $back = (string) ($_POST['redirect_page'] ?? 'home');

            $vid = (int) ($_POST['variant_id'] ?? 0);
            $res = add_to_storefront_cart($bid, $pid, $qty, $vid);

            $isAjax = !empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
            if ($isAjax) {
                header('Content-Type: application/json');
                $c = get_storefront_cart($bid);
                $cnt = 0;
                foreach ($c as $lineQty) { $cnt += (int)$lineQty; }
                echo json_encode([
                    'success' => !empty($res['success']),
                    'cart_count' => $cnt,
                    'message' => !empty($res['success']) ? 'Added to cart.' : ($res['error'] ?? 'Could not add item.')
                ]);
                exit;
            }

            set_flash(!empty($res['success']) ? 'success' : 'error', !empty($res['success']) ? 'Added to cart.' : ($res['error'] ?? 'Could not add item.'));
            $params = [];
            if ($back === 'product') {
                $rSku = trim((string) ($_POST['return_sku'] ?? $_GET['sku'] ?? ''));
                if ($rSku !== '') {
                    $params['sku'] = $rSku;
                } else {
                    $params['id'] = $pid > 0 ? $pid : (int) ($_POST['return_id'] ?? $_GET['id'] ?? 0);
                }
            }
            if (!empty($_GET['category_id'])) {
                $params['category_id'] = (int) $_GET['category_id'];
            }
            if (!empty($_GET['q'])) {
                $params['q'] = (string) $_GET['q'];
            }
            redirect(public_store_url($storeBiz, $back === 'product' ? 'product' : 'home', $params));
        }

        if ($action === 'buy_now') {
            $pid = (int) ($_POST['product_id'] ?? 0);
            $qty = max(1, (int) ($_POST['qty'] ?? 1));
            $vid = (int) ($_POST['variant_id'] ?? 0);
            $back = (string) ($_POST['redirect_page'] ?? 'home');
            $res = set_storefront_buynow($bid, $pid, $qty, $vid);

            $redirectPage = $back === 'product' ? 'product' : 'home';
            $params = ['buynow' => '1'];
            if ($redirectPage === 'product') {
                $rSku = trim((string) ($_POST['return_sku'] ?? $_GET['sku'] ?? ''));
                if ($rSku !== '') {
                    $params['sku'] = $rSku;
                } else {
                    $params['id'] = $pid > 0 ? $pid : (int) ($_POST['return_id'] ?? $_GET['id'] ?? 0);
                }
            }
            if (!empty($_GET['category_id'])) {
                $params['category_id'] = (int) $_GET['category_id'];
            }
            if (!empty($_GET['q'])) {
                $params['q'] = (string) $_GET['q'];
            }
            $redirectUrl = public_store_url($storeBiz, $redirectPage, $params);

            $isAjax = !empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => !empty($res['success']),
                    'has_location' => storefront_has_delivery_location($bid),
                    'redirect' => $redirectUrl,
                    'cart_count' => storefront_cart_count($bid),
                    'message' => !empty($res['success']) ? 'Proceeding to checkout.' : ($res['error'] ?? 'Could not start checkout.'),
                ]);
                exit;
            }

            if (!empty($res['success'])) {
                redirect($redirectUrl);
            }
            set_flash('error', $res['error'] ?? 'Could not start checkout.');
            $fallbackProductParams = [];
            $rSku = trim((string) ($_POST['return_sku'] ?? $_GET['sku'] ?? ''));
            if ($rSku !== '') {
                $fallbackProductParams['sku'] = $rSku;
            } elseif ($pid > 0) {
                $fallbackProductParams['id'] = $pid;
            }
            redirect(public_store_url($storeBiz, $redirectPage === 'product' ? 'product' : 'home', $redirectPage === 'product' ? $fallbackProductParams : []));
        }

        if ($action === 'update_cart') {
            $res = update_storefront_cart_qty($bid, (int) ($_POST['product_id'] ?? 0), (int) ($_POST['qty'] ?? 0), (int) ($_POST['variant_id'] ?? 0));
            if (empty($res['success']) && !empty($res['error'])) {
                set_flash('error', $res['error']);
            }
            $allowedReturn = ['home', 'product', 'cart', 'checkout', 'thanks', 'orders', 'order', 'invoices', 'addresses', 'profile'];
            $returnPage = (string) ($_POST['return_page'] ?? $page);
            if (!in_array($returnPage, $allowedReturn, true)) {
                $returnPage = 'home';
            }
            $params = ['cart' => '1'];
            if ($returnPage === 'product') {
                $rSku = trim((string) ($_POST['return_sku'] ?? $_GET['sku'] ?? ''));
                if ($rSku !== '') {
                    $params['sku'] = $rSku;
                } else {
                    $params['id'] = (int) ($_POST['return_id'] ?? $_GET['id'] ?? 0);
                }
            }
            if (!empty($_GET['category_id'])) {
                $params['category_id'] = (int) $_GET['category_id'];
            }
            if (!empty($_GET['q'])) {
                $params['q'] = (string) $_GET['q'];
            }
            $target = $returnPage === 'cart' ? 'home' : $returnPage;
            redirect(public_store_url($storeBiz, $target, $params));
        }

        if ($action === 'storefront_signout') {
            clear_storefront_shopper($bid);
            set_flash('success', 'Signed out.');
            redirect(public_store_url($storeBiz, 'home'));
        }

        if ($action === 'save_delivery_location') {
            $delName = storefront_clean_person_name((string) ($_POST['name'] ?? ''));
            $doorNo = trim((string) ($_POST['door_no'] ?? ''));
            $street = trim((string) ($_POST['street_area'] ?? ''));
            $city = trim((string) ($_POST['city'] ?? ''));
            $state = trim((string) ($_POST['state'] ?? ''));
            $pincode = trim((string) ($_POST['pincode'] ?? ''));
            $country = trim((string) ($_POST['country'] ?? 'India'));
            $phone = trim((string) ($_POST['phone'] ?? ''));

            $addrParts = array_filter([$doorNo, $street, $city, $state ? ($state . ($pincode ? ' - ' . $pincode : '')) : $pincode, $country]);
            $fullAddress = implode(', ', $addrParts);

            $savedLoc = [
                'name' => $delName,
                'door_no' => $doorNo,
                'street_area' => $street,
                'city' => $city,
                'state' => $state,
                'pincode' => $pincode,
                'country' => $country,
                'phone' => $phone,
                'formatted' => $fullAddress,
                'display' => $city !== '' ? ($street !== '' ? ($street . ', ' . $city) : $city) : ($state !== '' ? $state : ($doorNo !== '' ? $doorNo : $fullAddress)),
            ];
            save_storefront_delivery_location($bid, $savedLoc);
            persist_storefront_shopper_address($bid, $savedLoc);

            set_flash('success', 'Delivery address saved.');
            $retPage = (string)($_POST['return_page'] ?? $page);
            if ($retPage === 'buynow') {
                $bnParams = ['buynow' => '1'];
                $targetPage = 'home';
                if ($page === 'product' && (!empty($_GET['sku']) || !empty($_GET['id']))) {
                    $targetPage = 'product';
                    if (!empty($_GET['sku'])) {
                        $bnParams['sku'] = trim((string)$_GET['sku']);
                    } elseif (!empty($_GET['id'])) {
                        $bnParams['id'] = trim((string)$_GET['id']);
                    }
                }
                redirect(public_store_url($storeBiz, $targetPage, $bnParams));
            }
            if ($retPage === 'checkout' || $retPage === 'cart' || !empty($_SESSION['sf_cart_' . $bid])) {
                redirect(public_store_url($storeBiz, 'home', ['checkout' => 1]));
            }
            redirect(public_store_url($storeBiz, $retPage));
        }

        if ($action === 'update_profile' || $action === 'update_address') {
            $shopper = get_storefront_shopper($bid);
            if (!$shopper) {
                redirect(public_store_signin_url($storeBiz));
            }
            $res = update_storefront_shopper_profile($bid, (int) $shopper['id'], [
                'name' => (string) ($_POST['name'] ?? $shopper['name']),
                'email' => (string) ($_POST['email'] ?? $shopper['email']),
                'phone' => (string) ($_POST['phone'] ?? $shopper['phone']),
                'address' => (string) ($_POST['address'] ?? $shopper['address'] ?? ''),
            ]);
            set_flash(!empty($res['success']) ? 'success' : 'error', !empty($res['success']) ? 'Saved.' : ($res['error'] ?? 'Could not save.'));
            redirect(public_store_url($storeBiz, $action === 'update_address' ? 'addresses' : 'profile'));
        }

        if ($action === 'validate_store_coupon') {
            require_once __DIR__ . '/includes/promotions_db.php';
            $isBuyNowCoupon = storefront_checkout_is_buynow($bid, $_POST);
            $hydratedCoupon = $isBuyNowCoupon ? hydrate_storefront_buynow($bid) : hydrate_storefront_cart($bid);
            $code = strtoupper(trim((string) ($_POST['coupon_code'] ?? '')));
            if ($code === '') {
                clear_storefront_applied_coupon($bid);
                $enriched = storefront_apply_checkout_discounts($bid, $hydratedCoupon);
                header('Content-Type: application/json');
                echo json_encode(['valid' => true, 'removed' => true, 'totals' => storefront_checkout_totals_payload($enriched)]);
                exit;
            }
            $subtotal = (float) ($hydratedCoupon['subtotal'] ?? 0);
            $check = validate_and_apply_coupon($code, $subtotal, $bid);
            if (empty($check['valid'])) {
                header('Content-Type: application/json');
                echo json_encode(['valid' => false, 'error' => $check['error'] ?? 'Invalid coupon.']);
                exit;
            }
            set_storefront_applied_coupon($bid, [
                'coupon_id' => (int) $check['coupon_id'],
                'code' => (string) $check['code'],
            ]);
            $enriched = storefront_apply_checkout_discounts($bid, $hydratedCoupon);
            header('Content-Type: application/json');
            echo json_encode([
                'valid' => true,
                'code' => $check['code'],
                'totals' => storefront_checkout_totals_payload($enriched),
            ]);
            exit;
        }

        if ($action === 'remove_store_coupon') {
            clear_storefront_applied_coupon($bid);
            $isBuyNowCoupon = storefront_checkout_is_buynow($bid, $_POST);
            $hydratedCoupon = $isBuyNowCoupon ? hydrate_storefront_buynow($bid) : hydrate_storefront_cart($bid);
            $enriched = storefront_apply_checkout_discounts($bid, $hydratedCoupon);
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'totals' => storefront_checkout_totals_payload($enriched)]);
            exit;
        }

        if ($action === 'create_razorpay_order') {
            require_once __DIR__ . '/includes/payment_integrations_db.php';
            require_once __DIR__ . '/includes/razorpay_oauth.php';
            header('Content-Type: application/json');
            if (empty($brand['enable_razorpay']) || empty(get_active_store_payment_gateways($bid)['razorpay'])) {
                echo json_encode(['success' => false, 'error' => 'Razorpay is not enabled for this store.']);
                exit;
            }
            if (razorpay_checkout_key($bid) === '') {
                echo json_encode(['success' => false, 'error' => 'Razorpay is not configured for this store.']);
                exit;
            }
            $amount = (float) ($_POST['amount'] ?? 0);
            $amountPaise = (int) round($amount * 100);
            if ($amountPaise < 100) {
                echo json_encode(['success' => false, 'error' => 'Amount must be at least ₹1.00']);
                exit;
            }
            $receipt = 'STORE-' . $bid . '-' . time();
            $created = razorpay_create_order($amountPaise, $receipt, [
                'source' => 'online_store',
                'business_id' => (string) $bid,
            ], $bid);
            if (empty($created['success'])) {
                echo json_encode(['success' => false, 'error' => $created['error'] ?? 'Could not start Razorpay']);
                exit;
            }
            $storeName = (string) ($brand['display_name'] ?? 'Online Store');
            echo json_encode([
                'success' => true,
                'key' => razorpay_checkout_key($bid),
                'order_id' => $created['order']['id'],
                'amount' => $created['order']['amount'] ?? $amountPaise,
                'currency' => $created['order']['currency'] ?? 'INR',
                'name' => $storeName,
            ]);
            exit;
        }

        if ($action === 'place_order') {
            $isBuyNowCheckout = storefront_checkout_is_buynow($bid, $_POST);
            $shopper = get_storefront_shopper($bid);
            $checkoutAsGuest = !empty($_POST['checkout_as_guest']);
            $postPhone = trim((string) ($_POST['phone'] ?? ''));

            if (!$shopper && ($checkoutAsGuest || $postPhone !== '')) {
                $guestRes = storefront_ensure_guest_shopper($bid, [
                    'name' => (string) ($_POST['name'] ?? ''),
                    'phone' => $postPhone,
                    'email' => (string) ($_POST['email'] ?? ''),
                    'address' => (string) ($_POST['address'] ?? ''),
                ]);
                if (!empty($guestRes['success'])) {
                    $shopper = $guestRes['shopper'];
                } else {
                    $guestErr = is_array($guestRes['errors'] ?? null)
                        ? implode(' ', $guestRes['errors'])
                        : 'Could not continue as guest.';
                    set_flash('error', $guestErr);
                    $redirectParams = $isBuyNowCheckout ? ['buynow' => '1'] : ['checkout' => '1'];
                    redirect(public_store_url($storeBiz, 'home', $redirectParams));
                }
            }
            if (!$shopper) {
                set_flash('warning', 'Please enter your phone number to place your order.');
                redirect(public_store_signin_url($storeBiz, ['return' => $isBuyNowCheckout ? 'buynow' : 'checkout']));
            }
            try {
                $result = place_online_store_order($bid, [
                    'name' => (string) ($_POST['name'] ?? $shopper['name'] ?? ''),
                    'phone' => (string) ($_POST['phone'] ?? $shopper['phone'] ?? ''),
                    'email' => (string) ($_POST['email'] ?? $shopper['email'] ?? ''),
                    'address' => (string) ($_POST['address'] ?? $shopper['address'] ?? ''),
                    'notes' => (string) ($_POST['notes'] ?? ''),
                    'payment_method' => (string) ($_POST['payment_method'] ?? 'cod'),
                    'checkout_mode' => (string) ($_POST['checkout_mode'] ?? ($isBuyNowCheckout ? 'buynow' : '')),
                    'razorpay_order_id' => (string) ($_POST['razorpay_order_id'] ?? ''),
                    'razorpay_payment_id' => (string) ($_POST['razorpay_payment_id'] ?? ''),
                    'razorpay_signature' => (string) ($_POST['razorpay_signature'] ?? ''),
                    'buy_now' => $isBuyNowCheckout,
                    'coupon_id' => (int) ($_POST['coupon_id'] ?? 0),
                    'coupon_code' => (string) ($_POST['coupon_code'] ?? ''),
                ]);
            } catch (Throwable $placeEx) {
                error_log('Store place_order failed: ' . $placeEx->getMessage());
                $result = [
                    'success' => false,
                    'errors' => ['checkout' => 'Could not place order. Please try again or contact the store.'],
                ];
            }
            if (!empty($result['success'])) {
                $orderParams = [
                    'id' => (string) ($result['order_number'] ?? ''),
                    'new' => '1',
                ];
                if (!empty($result['invoice_number'])) {
                    $orderParams['invoice'] = (string) $result['invoice_number'];
                }
                redirect(public_store_url($storeBiz, 'order', $orderParams));
            }
            $msg = is_array($result['errors'] ?? null) ? implode(' ', $result['errors']) : 'Could not place order.';
            set_flash('error', $msg);
            $redirectPage = ($page === 'product' && (!empty($_GET['sku']) || !empty($_GET['id']))) ? 'product' : ($isBuyNowCheckout ? 'home' : 'checkout');
            $redirectParams = $isBuyNowCheckout ? ['buynow' => '1'] : [];
            if ($redirectPage === 'product') {
                if (!empty($_GET['sku'])) {
                    $redirectParams['sku'] = trim((string)$_GET['sku']);
                } elseif (!empty($_GET['id'])) {
                    $redirectParams['id'] = trim((string)$_GET['id']);
                }
            }
            redirect(public_store_url($storeBiz, $redirectPage, $redirectParams));
        }

        if ($action === 'cancel_order') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $orderNum = trim((string) ($_POST['order_number'] ?? ''));
            $shopper = get_storefront_shopper($bid);
            $res = cancel_storefront_order($bid, $orderId, $shopper ? (int)$shopper['id'] : null);
            if (!empty($res['success'])) {
                set_flash('success', $res['message'] ?? 'Order cancelled successfully.');
            } else {
                set_flash('error', $res['message'] ?? 'Could not cancel order.');
            }
            redirect(public_store_url($storeBiz, 'order', ['id' => $orderNum !== '' ? $orderNum : $orderId]));
        }

        if ($action === 'reorder') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $res = reorder_storefront_order($bid, $orderId);
            if (!empty($res['success'])) {
                set_flash('success', 'Items added to your cart.');
                redirect(public_store_url($storeBiz, 'checkout'));
            } else {
                set_flash('error', $res['message'] ?? 'Could not reorder items.');
                redirect(public_store_url($storeBiz, 'orders'));
            }
        }

        if ($action === 'subscribe_newsletter') {
            $email = (string) ($_POST['email'] ?? '');
            $res = subscribe_storefront_newsletter($bid, $email);
            $isAjax = !empty($_POST['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode($res);
                exit;
            }
            set_flash(!empty($res['success']) ? 'success' : 'error', $res['message'] ?? $res['error'] ?? 'Subscribed.');
            redirect(public_store_url($storeBiz, $page, $_GET));
        }
    }

    $cartCount = storefront_cart_count($bid);
    $currency = (string) ($storeSettings['currency_symbol'] ?? $storeBiz['currency_symbol'] ?? '₹');
    $homeUrl = public_store_url($storeBiz, 'home');
    $cartUrl = public_store_url($storeBiz, 'cart');
    $checkoutUrl = public_store_url($storeBiz, 'checkout');
    $drawerCart = storefront_apply_checkout_discounts($bid, hydrate_storefront_cart($bid));
    $cartCount = (int) ($drawerCart['count'] ?? $cartCount);
    $storeShopper = refresh_storefront_shopper($bid);
    restore_storefront_delivery_location($bid, $storeShopper);
    $buyNowCart = storefront_apply_checkout_discounts($bid, hydrate_storefront_buynow($bid));
    $hasSavedDeliveryLoc = storefront_has_delivery_location($bid, $storeShopper);
    $openAccountDrawer = !empty($_GET['account']);
    $openBuyNowFlow = !empty($_GET['buynow']) && !empty($buyNowCart['lines']);
    $openBuyNowAddress = $openBuyNowFlow && !$hasSavedDeliveryLoc;
    $openBuyNowSummary = $openBuyNowFlow && $hasSavedDeliveryLoc;
    $openOrderSummaryDirect = !empty($_GET['checkout']) || $openBuyNowSummary;
    $openCartDrawer = (!$openAccountDrawer) && (!empty($_GET['cart']) || $openOrderSummaryDirect || $page === 'cart');
    $storeCustomerLoggedIn = storefront_is_store_authenticated($bid);
    $checkoutReturnDefault = (!empty($_GET['buynow']) || !empty($buyNowCart['lines'])) ? 'buynow' : 'checkout';
    $storeCheckoutSigninUrl = public_store_signin_url($storeBiz, ['return' => $checkoutReturnDefault]);
    $storeCheckoutSignupUrl = public_store_signin_url($storeBiz, ['mode' => 'signup', 'return' => $checkoutReturnDefault]);
    if (in_array($page, ['orders', 'invoices', 'addresses', 'profile'], true) && !$storeShopper) {
        redirect(public_store_signin_url($storeBiz, ['return' => 'account']));
    }
}

if (!function_exists('sf_money')) {
    function sf_money(string $symbol, float $amount): string {
        $decimals = (floor($amount) == $amount) ? 0 : 2;
        return e($symbol) . number_format($amount, $decimals);
    }
}

if (!function_exists('sf_product_image')) {
    function sf_product_image(?string $path): string {
        return $path ? asset($path) : '';
    }
}

if (!function_exists('storefront_get_all_product_images')) {
    function storefront_get_all_product_images(array $p, int $businessId): array {
        $images = [];
        if (!empty($p['image_path'])) {
            $url = sf_product_image((string) $p['image_path']);
            if ($url && !in_array($url, $images, true)) {
                $images[] = $url;
            }
        }
        if (function_exists('get_product_variants')) {
            $vars = get_product_variants((int) ($p['id'] ?? 0), $businessId);
            foreach ($vars as $v) {
                if (!empty($v['image_path'])) {
                    $url = sf_product_image((string) $v['image_path']);
                    if ($url && !in_array($url, $images, true)) {
                        $images[] = $url;
                    }
                }
            }
        }
        if (function_exists('get_product_images')) {
            $gallery = get_product_images((int) ($p['id'] ?? 0), $businessId);
            foreach ($gallery as $g) {
                if (!empty($g['path'])) {
                    $url = sf_product_image((string) $g['path']);
                    if ($url && !in_array($url, $images, true)) {
                        $images[] = $url;
                    }
                }
            }
        }
        if (!empty($p['rear_image_path'])) {
            $url = sf_product_image((string) $p['rear_image_path']);
            if ($url && !in_array($url, $images, true)) {
                $images[] = $url;
            }
        }
        return $images;
    }
}

if (!function_exists('storefront_get_product_media')) {
    function storefront_get_product_media(array $p, int $businessId): array {
        $media = [];
        $added = [];

        // 1. Front image
        if (!empty($p['image_path'])) {
            $url = sf_product_image((string) $p['image_path']);
            if ($url && !in_array($url, $added, true)) {
                $media[] = ['type' => 'image', 'url' => $url, 'is_video' => false];
                $added[] = $url;
            }
        }

        // 2. Product Video (1 video per item)
        if (!empty($p['video_path'])) {
            $vidUrl = asset($p['video_path']);
            $media[] = [
                'type' => 'video',
                'url' => $vidUrl,
                'is_video' => true,
                'poster' => !empty($added[0]) ? $added[0] : ''
            ];
        }

        // 3. Variant Images
        if (function_exists('get_product_variants')) {
            $vars = get_product_variants((int) ($p['id'] ?? 0), $businessId);
            foreach ($vars as $v) {
                if (!empty($v['image_path'])) {
                    $url = sf_product_image((string) $v['image_path']);
                    if ($url && !in_array($url, $added, true)) {
                        $media[] = ['type' => 'image', 'url' => $url, 'is_video' => false, 'variant_id' => (int) $v['id']];
                        $added[] = $url;
                    }
                }
            }
        }

        // 4. Additional Images
        if (function_exists('get_product_images')) {
            $gallery = get_product_images((int) ($p['id'] ?? 0), $businessId);
            foreach ($gallery as $g) {
                if (!empty($g['path'])) {
                    $url = sf_product_image((string) $g['path']);
                    if ($url && !in_array($url, $added, true)) {
                        $media[] = ['type' => 'image', 'url' => $url, 'is_video' => false];
                        $added[] = $url;
                    }
                }
            }
        }

        // 5. Rear Image
        if (!empty($p['rear_image_path'])) {
            $url = sf_product_image((string) $p['rear_image_path']);
            if ($url && !in_array($url, $added, true)) {
                $media[] = ['type' => 'image', 'url' => $url, 'is_video' => false];
                $added[] = $url;
            }
        }

        return $media;
    }
}

if (!function_exists('storefront_parse_product_display_info')) {
    function storefront_parse_product_display_info(array $p, int $businessId): array {
        $isVariable = (($p['product_type'] ?? '') === 'variable');
        $variants = ($isVariable && function_exists('get_product_variants')) ? get_product_variants((int) $p['id'], $businessId) : [];
        $varCount = count($variants);
        
        $attrText = '';
        $mrp = (float) ($p['mrp'] ?? 0);
        $sellingPrice = (float) ($p['selling_price'] ?? 0);
        
        if ($isVariable && $varCount > 0) {
            $firstVar = $variants[0];
            $vName = trim((string) ($firstVar['variant_name'] ?? ''));
            
            if (!empty($firstVar['selling_price']) && (float) $firstVar['selling_price'] > 0) {
                $sellingPrice = (float) $firstVar['selling_price'];
            }
            if (!empty($firstVar['cost_price']) && (float) ($firstVar['mrp'] ?? 0) > 0) {
                $mrp = (float) $firstVar['mrp'];
            }
            
            if ($vName !== '') {
                if (stripos($vName, 'COLOUR:') !== false || stripos($vName, 'SIZE:') !== false) {
                    $attrText = strtoupper($vName);
                } elseif (strpos($vName, '/') !== false) {
                    $parts = array_map('trim', explode('/', $vName));
                    if (count($parts) >= 2) {
                        $attrText = 'COLOUR: ' . strtoupper($parts[0]) . ', SIZES: ' . strtoupper($parts[1]);
                    } else {
                        $attrText = 'COLOUR: ' . strtoupper($vName);
                    }
                } elseif (strpos($vName, '-') !== false && !is_numeric($vName)) {
                    $parts = array_map('trim', explode('-', $vName));
                    if (count($parts) >= 2 && !is_numeric($parts[0])) {
                        $attrText = 'COLOUR: ' . strtoupper($parts[0]) . ', SIZES: ' . strtoupper($parts[1]);
                    } else {
                        $attrText = 'COLOUR: ' . strtoupper($vName);
                    }
                } else {
                    $attrText = 'COLOUR: ' . strtoupper($vName);
                }
            }
        } else {
            $pName = (string) ($p['name'] ?? '');
            if (preg_match('/-([a-zA-Z\s]+)-([a-zA-Z0-9]+)$/i', $pName, $m)) {
                $attrText = 'COLOUR: ' . strtoupper(trim($m[1])) . ', SIZES: ' . strtoupper(trim($m[2]));
            } elseif (preg_match('/-([a-zA-Z\s]+)$/i', $pName, $m)) {
                $attrText = 'COLOUR: ' . strtoupper(trim($m[1]));
            }
        }

        $discountPercent = 0;
        if ($mrp > $sellingPrice && $mrp > 0) {
            $discountPercent = (int) round((($mrp - $sellingPrice) / $mrp) * 100);
        }

        return [
            'variants' => $variants,
            'variant_count' => $varCount,
            'variantCount' => $varCount,
            'attr_text' => $attrText,
            'attrText' => $attrText,
            'selling_price' => $sellingPrice,
            'mrp' => $mrp,
            'discount_percent' => $discountPercent,
        ];
    }
}

$favicon = get_storefront_dynamic_favicon_url($brand, $pageTitle);
$fontSize = (isset($brand['font_size']) && in_array($brand['font_size'], ['small', 'medium', 'large'], true)) ? $brand['font_size'] : 'medium';
$headerText = (string) ($brand['header_text_color'] ?? '#ffffff');
$buttonText = (string) ($brand['button_text_color'] ?? '#ffffff');

$searchCategories = [];
if (!empty($bid)) {
    try {
        $rawCats = get_categories('', 'active', $bid);
        foreach ($rawCats as $rc) {
            $cName = trim((string) ($rc['name'] ?? ''));
            if ($cName !== '' && !in_array($cName, $searchCategories, true)) {
                $searchCategories[] = $cName;
            }
        }
    } catch (Throwable $e) {}

    if (count($searchCategories) < 4) {
        try {
            $rawProds = get_products('', null, 'active', '', $bid, '', true);
            foreach ($rawProds as $rp) {
                $pName = trim((string) ($rp['name'] ?? ''));
                if ($pName !== '' && !in_array($pName, $searchCategories, true)) {
                    $searchCategories[] = $pName;
                }
                if (count($searchCategories) >= 6) {
                    break;
                }
            }
        } catch (Throwable $e) {}
    }
}
if (empty($searchCategories)) {
    $searchCategories = ['All Products', 'Fresh Items', 'Best Sellers'];
} elseif (count($searchCategories) === 1) {
    $searchCategories[] = 'All Products';
    $searchCategories[] = 'Best Sellers';
}
$cssVersion = (@filemtime(__DIR__ . '/assets/css/storefront.css') ?: 20) . '.' . 102;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($pageTitle) ?></title>
    <?= render_storefront_favicon_tags($brand, $pageTitle) ?>
    <link rel="stylesheet" href="<?= asset('assets/css/storefront.css') ?>?v=<?= $cssVersion ?>">
    <style>
        :root {
            --ms-header: <?= e($brand['header_color']) ?>;
            --ms-header-text: <?= e($headerText) ?>;
            --ms-accent: <?= e($brand['accent_color']) ?>;
            --ms-btn-text: <?= e($buttonText) ?>;
            --ms-font: <?= $fontSize === 'small' ? '13px' : ($fontSize === 'large' ? '16px' : '14px') ?>;
        }
        body.ms-body { font-size: var(--ms-font); }
        .ms-top-nav, .ms-title, .ms-nav-item, .ms-location-widget { color: var(--ms-header-text, #ffffff); }
        .ms-add-btn, .ms-btn { color: var(--ms-btn-text, #ffffff); }

        /* Critical Search Overlay Styles to eliminate caching/rendering glitches */
        .ms-search-wrap {
            position: relative;
            flex: 1 1 auto;
            max-width: 560px;
            min-width: 0;
            margin: 0;
        }
        .ms-search-box {
            position: relative;
            width: 100%;
            display: flex;
            align-items: center;
        }
        .ms-search {
            width: 100%;
            border: 0;
            border-radius: 999px;
            padding: 10px 16px 10px 40px;
            font: inherit;
            font-size: 14px;
            background: #ffffff;
            color: #0f172a;
            outline: none;
            position: relative;
            z-index: 1;
        }
        .ms-search::placeholder {
            color: transparent !important;
        }
        .ms-search-placeholder {
            position: absolute !important;
            left: 40px !important;
            right: 16px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            display: flex !important;
            align-items: center !important;
            pointer-events: none !important;
            z-index: 2 !important;
            font-size: 13.5px !important;
            color: #94a3b8 !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            height: 22px !important;
        }
        .ms-search-wrap.is-active .ms-search-placeholder,
        .ms-search-wrap.has-val .ms-search-placeholder {
            display: none !important;
        }
        .ms-sp-prefix {
            font-weight: 500;
            color: #94a3b8;
            flex-shrink: 0;
        }
        .ms-sp-track {
            position: relative;
            display: inline-block;
            height: 22px;
            overflow: hidden;
            vertical-align: middle;
            margin-left: 2px;
            flex: 1;
            min-width: 0;
        }
        .ms-sp-word {
            display: block;
            line-height: 22px;
            font-weight: 600;
            color: #475569;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            transform: translate3d(0, 0, 0);
            will-change: transform, opacity;
        }
        .ms-sp-word.ms-slide-in {
            animation: msSearchSlideIn 0.3s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
        .ms-sp-word.ms-slide-out {
            animation: msSearchSlideOut 0.26s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
        @keyframes msSearchSlideIn {
            0% { transform: translate3d(0, 80%, 0); opacity: 0; }
            100% { transform: translate3d(0, 0, 0); opacity: 1; }
        }
        @keyframes msSearchSlideOut {
            0% { transform: translate3d(0, 0, 0); opacity: 1; }
            100% { transform: translate3d(0, -80%, 0); opacity: 0; }
        }
        @media (max-width: 768px) {
            .ms-search-wrap {
                order: 3;
                width: 100%;
                max-width: 100%;
                flex: 1 1 100%;
            }
            .ms-search {
                padding: 9px 14px 9px 38px;
                font-size: 13.5px;
            }
            .ms-search-placeholder {
                left: 38px !important;
                right: 14px !important;
                font-size: 13px !important;
            }
        }

        /* Storefront Organic Wavy Footer */
        .ms-footer-wave-wrap {
            position: relative;
            width: 100%;
            overflow: hidden;
            line-height: 0;
            margin-top: 50px;
            margin-bottom: -2px;
            pointer-events: none;
            z-index: 1;
        }
        .ms-footer-wave-svg {
            position: relative;
            display: block;
            width: 100%;
            height: 95px;
            margin-bottom: -1px;
        }
        @media (max-width: 768px) {
            .ms-footer-wave-svg {
                height: 55px;
            }
        }
        .ms-footer {
            width: 100%;
            background-color: <?= e($brand['footer_bg_color'] ?: '#143d36') ?>;
            color: <?= e($brand['footer_text_color'] ?: '#ffffff') ?>;
            padding: 30px 28px 28px;
            box-sizing: border-box;
            position: relative;
            z-index: 2;
            margin-top: 0;
        }
        .ms-footer-wrap {
            max-width: 1240px;
            margin: 0 auto;
        }
        .ms-footer-grid {
            display: grid;
            grid-template-columns: 1.35fr 0.9fr 1.05fr 1.3fr;
            gap: 40px 36px;
            margin-bottom: 36px;
        }

        /* Compact Buy Now Buttons */
        .ms-card-buy-btn {
            width: 100%;
            height: 32px;
            margin-top: 6px;
            background: #ffffff;
            color: <?= e($brand['header_color'] ?: '#ea580c') ?>;
            border: 1.5px solid <?= e($brand['header_color'] ?: '#ea580c') ?>;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            cursor: pointer;
            transition: all 0.15s ease;
            box-sizing: border-box;
        }
        .ms-card-buy-btn:hover {
            background: <?= e($brand['header_color'] ?: '#ea580c') ?>;
            color: #ffffff;
        }
        .ms-pdp-buy-btn {
            width: 100%;
            height: 44px;
            background: #ffffff;
            color: <?= e($brand['header_color'] ?: '#ea580c') ?>;
            border: 2px solid <?= e($brand['header_color'] ?: '#ea580c') ?>;
            border-radius: 8px;
            font-size: 14.5px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.15s ease;
            box-sizing: border-box;
        }
        .ms-pdp-buy-btn:hover {
            background: <?= e($brand['header_color'] ?: '#ea580c') ?>;
            color: #ffffff;
        }
        .sf-variant-row { margin-bottom: 12px; }
        .sf-variant-label { display: block; font-size: 12px; font-weight: 800; color: #0f172a; margin-bottom: 8px; }
        .sf-variant-chips { display: flex; flex-wrap: wrap; gap: 8px; }
        .sf-variant-chip {
            border: 1px solid #cbd5e1; background: #fff; border-radius: 999px; padding: 7px 12px;
            font-size: 13px; font-weight: 700; cursor: pointer; color: #0f172a;
        }
        .sf-variant-chip.on { background: <?= e($brand['header_color'] ?: '#0f4c3a') ?>; border-color: <?= e($brand['header_color'] ?: '#0f4c3a') ?>; color: #fff; }
        .sf-variant-chip:disabled, .sf-variant-chip.off { opacity: 0.45; cursor: not-allowed; }
        .sf-variant-meta { font-size: 12.5px; font-weight: 700; color: #475569; min-height: 18px; }
        .sf-variant-modal {
            position: fixed; inset: 0; background: rgba(15,23,42,0.45); z-index: 12000;
            display: none; align-items: center; justify-content: center; padding: 16px;
        }
        .sf-variant-modal.open { display: flex; }
        .sf-variant-modal-box {
            width: 100%; max-width: 420px; background: #fff; border-radius: 14px; padding: 18px 16px 16px;
            box-shadow: 0 20px 50px rgba(15,23,42,0.18);
        }
        .sf-variant-modal-title { font-size: 17px; font-weight: 800; color: #0f172a; margin: 0 0 14px; }
        .sf-variant-modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 16px; }
        .ms-footer-col-title {
            font-size: 13.5px;
            font-weight: 800;
            color: inherit;
            margin: 0 0 18px 0;
            letter-spacing: 0.07em;
            text-transform: uppercase;
            opacity: 0.95;
        }
        .ms-footer-brand-logo {
            max-height: 46px;
            max-width: 180px;
            object-fit: contain;
            margin-bottom: 14px;
            display: block;
        }
        .ms-footer-brand-title {
            font-size: 26px;
            font-weight: 800;
            line-height: 1.2;
            letter-spacing: -0.02em;
            margin-bottom: 14px;
            color: inherit;
        }
        .ms-footer-about-text {
            font-size: 13px;
            line-height: 1.6;
            opacity: 0.88;
            margin-bottom: 16px;
            max-width: 320px;
            color: inherit;
        }
        .ms-footer-contact-info {
            display: flex;
            flex-direction: column;
            gap: 5px;
            font-size: 13px;
            opacity: 0.92;
        }
        .ms-footer-contact-info a {
            color: inherit;
            text-decoration: none;
        }
        .ms-footer-contact-info a:hover {
            text-decoration: underline;
        }
        .ms-footer-nav-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .ms-footer-nav-item a {
            color: inherit;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            opacity: 0.85;
            transition: opacity 0.15s, transform 0.15s;
            display: inline-block;
        }
        .ms-footer-nav-item a:hover {
            opacity: 1;
            text-decoration: underline;
            transform: translateX(2px);
        }
        .ms-footer-news-desc {
            font-size: 13px;
            line-height: 1.5;
            opacity: 0.88;
            margin-bottom: 14px;
            color: inherit;
        }
        .ms-footer-news-form {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-width: 340px;
        }
        .ms-footer-email-input {
            width: 100%;
            border: 1px solid rgba(255,255,255,0.45);
            background: rgba(255,255,255,0.06);
            color: #ffffff;
            border-radius: 4px;
            padding: 10px 14px;
            font-size: 13.5px;
            outline: none;
            box-sizing: border-box;
            transition: border-color 0.15s, background 0.15s;
        }
        .ms-footer-email-input:focus {
            border-color: #ffffff;
            background: rgba(255,255,255,0.15);
        }
        .ms-footer-email-input::placeholder {
            color: rgba(255,255,255,0.7);
        }
        .ms-footer-signup-btn {
            width: 120px;
            background: #ffffff;
            color: <?= e($brand['footer_bg_color'] ?: '#0d3830') ?>;
            font-size: 12.5px;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            border: none;
            border-radius: 4px;
            padding: 10px 16px;
            cursor: pointer;
            transition: transform 0.15s, box-shadow 0.15s, opacity 0.15s;
            text-align: center;
        }
        .ms-footer-signup-btn:hover {
            opacity: 0.95;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .ms-footer-socials {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 18px;
        }
        .ms-footer-social-icon {
            color: inherit;
            opacity: 0.92;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.25);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            flex-shrink: 0;
        }
        .ms-footer-social-icon:hover {
            opacity: 1;
            background: #ffffff;
            color: <?= e($brand['footer_bg_color'] ?: '#0d3830') ?>;
            transform: translateY(-3px) scale(1.08);
            box-shadow: 0 6px 16px rgba(0,0,0,0.28);
        }
        .ms-footer-social-icon svg {
            width: 22px;
            height: 22px;
        }
        .ms-footer-disclaimer-wrap {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-top: 6px;
            cursor: pointer;
        }
        .ms-footer-disclaimer-wrap input[type="checkbox"] {
            margin-top: 3px;
            width: 13px;
            height: 13px;
            accent-color: #ffffff;
            cursor: pointer;
            flex-shrink: 0;
        }
        .ms-footer-disclaimer-text {
            font-size: 11px;
            line-height: 1.45;
            opacity: 0.82;
            color: inherit;
        }
        .ms-footer-bottom-bar {
            border-top: 1px dashed rgba(255,255,255,0.22);
            padding-top: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            font-size: 12.5px;
            opacity: 0.9;
        }
        .ms-footer-payments-wrap {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .ms-footer-pay-badges {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
        }
        .ms-pay-badge {
            background: #ffffff;
            color: #0f172a;
            padding: 2px 7px;
            border-radius: 4px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.18);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 24px;
            box-sizing: border-box;
            border: 1px solid rgba(0,0,0,0.06);
        }
        .ms-pay-badge svg {
            display: block;
            max-height: 16px;
            width: auto;
        }
        .ms-footer-totop-btn {
            background: rgba(255,255,255,0.1);
            color: inherit;
            border: 1px solid rgba(255,255,255,0.35);
            border-radius: 4px;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .ms-footer-totop-btn:hover {
            background: #ffffff;
            color: <?= e($brand['footer_bg_color'] ?: '#0d3830') ?>;
            border-color: #ffffff;
        }

        /* Floating WhatsApp Icon Widget */
        .ms-wa-floating-btn {
            position: fixed;
            bottom: 28px;
            right: 28px;
            z-index: 999;
            width: 54px;
            height: 54px;
            border-radius: 50%;
            background: #25D366;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 18px rgba(37, 211, 102, 0.45);
            text-decoration: none;
            transition: transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.2s ease;
        }
        .ms-wa-floating-btn:hover {
            transform: scale(1.08) translateY(-2px);
            box-shadow: 0 8px 24px rgba(37, 211, 102, 0.6);
            color: #ffffff;
        }
        .ms-wa-floating-btn svg {
            width: 30px;
            height: 30px;
            fill: #ffffff;
        }
        .ms-wa-badge {
            position: absolute;
            top: -2px;
            right: -2px;
            width: 12px;
            height: 12px;
            background: #22c55e;
            border: 2px solid #ffffff;
            border-radius: 50%;
        }

        @media (max-width: 992px) {
            .ms-footer-grid {
                grid-template-columns: 1fr 1fr;
                gap: 32px;
            }
        }
        @media (max-width: 600px) {
            .ms-footer {
                padding: 28px 18px 24px;
            }
            .ms-footer-grid {
                grid-template-columns: 1fr;
                gap: 28px;
            }
            .ms-footer-news-form {
                max-width: 100%;
            }
            .ms-footer-bottom-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 14px;
            }
            .ms-footer-payments-wrap {
                width: 100%;
                justify-content: space-between;
            }
            .ms-wa-floating-btn {
                bottom: 82px;
                right: 18px;
                width: 48px;
                height: 48px;
            }
            .ms-wa-floating-btn svg {
                width: 26px;
                height: 26px;
            }
        }

        /* Legal & Contact Us Pages */
        .ms-legal-card {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            padding: 36px 32px;
            max-width: 860px;
            margin: 20px auto 40px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .ms-legal-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13.5px;
            font-weight: 600;
            color: #64748b;
            text-decoration: none;
            margin-bottom: 20px;
            transition: color 0.15s;
        }
        .ms-legal-back:hover {
            color: #0f172a;
        }
        .ms-legal-title {
            font-size: 26px;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 6px;
            line-height: 1.25;
        }
        .ms-legal-subtitle {
            font-size: 14.5px;
            color: #64748b;
            margin: 0 0 24px;
        }
        .ms-legal-meta {
            font-size: 12.5px;
            color: #94a3b8;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid #f1f5f9;
        }
        .ms-legal-content {
            font-size: 14.5px;
            color: #334155;
            line-height: 1.7;
        }
        .ms-legal-content h3 {
            font-size: 16.5px;
            font-weight: 700;
            color: #0f172a;
            margin: 24px 0 8px;
        }
        .ms-legal-content p {
            margin: 0 0 14px;
        }
        .ms-legal-content ul {
            margin: 0 0 16px 20px;
            padding: 0;
        }
        .ms-legal-content li {
            margin-bottom: 6px;
        }

        /* Contact Us Grid */
        .ms-contact-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 16px;
            margin-top: 24px;
        }
        .ms-contact-card {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            padding: 18px 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            transition: border-color 0.15s, transform 0.15s;
        }
        .ms-contact-card:hover {
            border-color: #cbd5e1;
            transform: translateY(-1px);
        }
        .ms-contact-icon {
            width: 42px;
            height: 42px;
            border-radius: 8px;
            background: #e2e8f0;
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .ms-contact-label {
            font-size: 12.5px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            margin-bottom: 4px;
        }
        .ms-contact-val {
            font-size: 14.5px;
            font-weight: 600;
            color: #0f172a;
            text-decoration: none;
            line-height: 1.4;
            display: block;
        }
        a.ms-contact-val:hover {
            color: var(--ms-accent, #2563eb);
            text-decoration: underline;
        }
        .ms-contact-card-wa {
            background: #f0fdf4;
            border-color: #bbf7d0;
        }
        .ms-contact-icon-wa {
            background: #22c55e;
            color: #ffffff;
        }
        .ms-contact-val-wa {
            color: #166534 !important;
            font-weight: 700;
        }

        /* 3-Column Product Grid & Enlarged Image Architecture */
        .ms-item-grid {
            display: grid !important;
            grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
            gap: 24px !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }
        @media (max-width: 992px) {
            .ms-item-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 16px !important;
            }
        }
        @media (max-width: 640px) {
            .ms-item-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 10px !important;
            }
        }

        /* High-Converting Isolated Image Card & Centered Layout Architecture */
        .ms-product-card {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
            display: flex !important;
            flex-direction: column !important;
            align-items: stretch !important;
            justify-content: flex-start !important;
            box-sizing: border-box !important;
            min-width: 0 !important;
            text-decoration: none !important;
        }

        /* Image Section as its Own Dedicated White Floating Card Box */
        .ms-product-img-wrap {
            width: 100% !important;
            height: 440px !important;
            background: #ffffff !important;
            border-radius: 16px !important;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05), 0 1px 3px rgba(0, 0, 0, 0.02) !important;
            border: 1px solid #f1f5f9 !important;
            position: relative !important;
            overflow: hidden !important;
            user-select: none !important;
            padding: 16px !important;
            box-sizing: border-box !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .ms-product-card:hover .ms-product-img-wrap {
            transform: translateY(-4px) !important;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.09) !important;
        }
        @media (max-width: 1400px) {
            .ms-product-img-wrap {
                height: 400px !important;
            }
        }
        @media (max-width: 1200px) {
            .ms-product-img-wrap {
                height: 360px !important;
            }
        }
        @media (max-width: 992px) {
            .ms-product-img-wrap {
                height: 300px !important;
                padding: 12px !important;
            }
        }
        @media (max-width: 640px) {
            .ms-product-img-wrap {
                height: 220px !important;
                padding: 8px !important;
                border-radius: 12px !important;
            }
        }
        .ms-product-img-wrap img {
            width: 100% !important;
            height: 100% !important;
            object-fit: contain !important;
            object-position: center !important;
            transition: transform 0.3s ease !important;
        }
        .ms-product-card:hover .ms-product-img-wrap img {
            transform: scale(1.03) !important;
        }

        .ms-card-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.94);
            color: #0f172a;
            border: 1px solid rgba(203, 213, 225, 0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
            z-index: 5;
            opacity: 0.88;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.14);
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            padding: 0 0 2px 0;
        }
        .ms-card-arrow:hover {
            opacity: 1;
            background: #ffffff;
            transform: translateY(-50%) scale(1.12);
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.22);
        }
        .ms-card-arrow-prev { left: 6px; }
        .ms-card-arrow-next { right: 6px; }
        .ms-card-dots {
            position: absolute;
            bottom: 6px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            gap: 4px;
            z-index: 4;
            pointer-events: none;
        }
        .ms-card-dot {
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: rgba(148, 163, 184, 0.6);
            transition: all 0.2s ease;
        }
        .ms-card-dot.is-active {
            background: #0f172a;
            width: 13px;
            border-radius: 999px;
        }

        .ms-confirm-modal-overlay {
            position: fixed !important;
            inset: 0 !important;
            z-index: 999999 !important;
            background: rgba(15, 23, 42, 0.65) !important;
            backdrop-filter: blur(4px) !important;
            -webkit-backdrop-filter: blur(4px) !important;
            display: none;
            align-items: center !important;
            justify-content: center !important;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.22s ease;
            padding: 16px !important;
        }
        .ms-confirm-modal-overlay.is-open {
            opacity: 1 !important;
            pointer-events: auto !important;
            display: flex !important;
        }
        .ms-confirm-dialog {
            background: #ffffff !important;
            border-radius: 16px !important;
            padding: 24px 22px 20px !important;
            max-width: 380px !important;
            width: 100% !important;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35) !important;
            transform: translateY(12px) scale(0.96);
            transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            box-sizing: border-box !important;
            position: relative !important;
            z-index: 1000000 !important;
        }
        .ms-confirm-modal-overlay.is-open .ms-confirm-dialog {
            transform: translateY(0) scale(1) !important;
        }

        /* Product Body & Typography Below the Image Box */
        .ms-product-body {
            padding: 16px 0 0 0 !important;
            display: flex !important;
            flex-direction: column !important;
            align-items: stretch !important;
            justify-content: space-between !important;
            text-align: center !important;
            flex: 1 !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }
        .ms-product-body > div {
            width: 100% !important;
            display: flex !important;
            flex-direction: column !important;
            align-items: stretch !important;
            box-sizing: border-box !important;
        }
        .ms-product-name {
            font-size: 15px !important;
            font-weight: 700 !important;
            color: #111827 !important;
            text-align: center !important;
            line-height: 1.4 !important;
            margin: 0 0 4px 0 !important;
            display: -webkit-box !important;
            -webkit-line-clamp: 2 !important;
            -webkit-box-orient: vertical !important;
            overflow: hidden !important;
            word-break: break-word !important;
            text-decoration: none !important;
            transition: color 0.15s ease !important;
        }
        .ms-product-name:hover {
            color: #f97316 !important;
            text-decoration: underline !important;
        }
        .ms-product-attr {
            font-size: 12px !important;
            font-weight: 500 !important;
            color: #6b7280 !important;
            text-align: center !important;
            line-height: 1.35 !important;
            margin: 2px 0 4px !important;
            display: -webkit-box !important;
            -webkit-line-clamp: 1 !important;
            -webkit-box-orient: vertical !important;
            overflow: hidden !important;
        }
        .ms-product-variants-link {
            font-size: 11.5px !important;
            font-weight: 600 !important;
            color: #f97316 !important;
            text-align: center !important;
            text-decoration: underline !important;
            margin-bottom: 4px !important;
            display: inline-block !important;
        }

        .ms-product-price-row {
            display: flex !important;
            align-items: baseline !important;
            justify-content: center !important;
            gap: 6px !important;
            flex-wrap: wrap !important;
            margin: 4px 0 12px 0 !important;
            width: 100% !important;
            text-align: center !important;
            overflow: hidden !important;
        }
        .ms-product-price {
            font-size: 15px !important;
            font-weight: 800 !important;
            color: #f97316 !important;
            letter-spacing: -0.01em !important;
            white-space: nowrap !important;
            line-height: 1.2 !important;
        }
        .ms-product-mrp {
            font-size: 12px !important;
            font-weight: 500 !important;
            color: #64748b !important;
            text-decoration: line-through !important;
            white-space: nowrap !important;
            line-height: 1.2 !important;
        }
        @media (max-width: 640px) {
            .ms-product-price-row {
                gap: 4px !important;
                margin: 3px 0 8px 0 !important;
            }
            .ms-product-price {
                font-size: 14px !important;
            }
            .ms-product-mrp {
                font-size: 11.5px !important;
            }
        }

        .ms-card-add-form {
            width: 100% !important;
            display: block !important;
            margin: 0 !important;
            box-sizing: border-box !important;
        }

        /* High-Converting Add to Cart Button Matching Reference */
        .ms-card-add-btn {
            width: 100% !important;
            height: 40px !important;
            min-height: 40px !important;
            padding: 0 16px !important;
            background: #f97316 !important;
            color: #ffffff !important;
            border: 1.5px solid #ea580c !important;
            border-radius: 8px !important;
            font-size: 14.5px !important;
            font-weight: 800 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 7px !important;
            cursor: pointer !important;
            text-decoration: none !important;
            position: relative !important;
            z-index: 1 !important;
            overflow: hidden !important;
            transition: color 0.3s cubic-bezier(0.16, 1, 0.3, 1), 
                        border-color 0.3s cubic-bezier(0.16, 1, 0.3, 1), 
                        transform 0.25s cubic-bezier(0.16, 1, 0.3, 1), 
                        box-shadow 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
            box-shadow: 0 2px 8px rgba(249, 115, 22, 0.22) !important;
            box-sizing: border-box !important;
        }
        .ms-card-add-btn::before {
            content: '' !important;
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            width: 50.5% !important;
            height: 100% !important;
            background: #ffffff !important;
            z-index: -1 !important;
            transform: translateX(-100%) !important;
            transition: transform 0.32s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .ms-card-add-btn::after {
            content: '' !important;
            position: absolute !important;
            top: 0 !important;
            right: 0 !important;
            width: 50.5% !important;
            height: 100% !important;
            background: #ffffff !important;
            z-index: -1 !important;
            transform: translateX(100%) !important;
            transition: transform 0.32s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .ms-card-add-btn:hover:not(:disabled)::before,
        .ms-card-add-btn:hover:not(:disabled)::after {
            transform: translateX(0) !important;
        }
        .ms-card-add-btn:hover:not(:disabled) {
            color: #ea580c !important;
            border-color: #ea580c !important;
            transform: translateY(-2px) !important;
            box-shadow: 0 6px 18px rgba(249, 115, 22, 0.35) !important;
        }
        .ms-card-add-btn:active:not(:disabled) {
            transform: scale(0.97) !important;
            box-shadow: 0 2px 4px rgba(249, 115, 22, 0.2) !important;
        }
        .ms-card-add-btn span {
            position: relative !important;
            z-index: 2 !important;
            transition: all 0.25s ease !important;
            font-size: 14.5px !important;
            font-weight: 800 !important;
            letter-spacing: 0.01em !important;
        }
        .ms-card-add-btn:hover:not(:disabled) span {
            color: #ea580c !important;
        }
        .ms-card-add-btn.is-success-pop {
            animation: msPopBurst 0.4s cubic-bezier(0.16, 1, 0.3, 1);
        }
        @keyframes msPopBurst {
            0% { transform: scale(0.92); }
            50% { transform: scale(1.06); }
            100% { transform: scale(1); }
        }
        .ms-card-add-btn.is-disabled, .ms-card-add-btn:disabled {
            background: #f1f5f9 !important;
            border-color: #e2e8f0 !important;
            color: #94a3b8 !important;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }
        .ms-card-add-btn.is-disabled::before, .ms-card-add-btn:disabled::before {
            display: none;
        }

        /* PDP Gallery Multi-Image Carousel & Thumbnails */
        .ms-pdp-gallery-card {
            background: #ffffff;
            border: 1px solid #f1f5f9;
            border-radius: 14px;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            padding: 16px;
        }
        .ms-pdp-main-wrap {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 320px;
            max-height: 440px;
            width: 100%;
        }
        .ms-pdp-main-wrap img {
            max-width: 100%;
            max-height: 420px;
            object-fit: contain;
        }
        .ms-pdp-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.95);
            color: #0f172a;
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 700;
            cursor: pointer;
            z-index: 5;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
            transition: all 0.2s ease;
            padding: 0 0 2px 0;
            user-select: none;
        }
        .ms-pdp-arrow:hover {
            background: #ffffff;
            transform: translateY(-50%) scale(1.1);
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.22);
        }
        .ms-pdp-arrow-prev { left: 8px; }
        .ms-pdp-arrow-next { right: 8px; }
        .ms-pdp-thumbs {
            display: flex;
            gap: 8px;
            margin-top: 14px;
            overflow-x: auto;
            padding: 4px 2px;
            justify-content: center;
        }
        .ms-pdp-thumb {
            width: 58px;
            height: 58px;
            border-radius: 8px;
            border: 2px solid #e2e8f0;
            overflow: hidden;
            cursor: pointer;
            flex-shrink: 0;
            padding: 3px;
            background: #fff;
            transition: all 0.2s ease;
        }
        .ms-pdp-thumb img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        .ms-pdp-thumb.is-active, .ms-pdp-thumb:hover {
            border-color: #0f172a;
        }

        /* Top Running Announcement Bar */
        .ms-announcement-bar {
            position: relative;
            width: 100%;
            overflow: hidden;
            display: flex;
            align-items: center;
            height: 36px;
            font-size: 12.5px;
            font-weight: 700;
            letter-spacing: 0.02em;
            z-index: 45;
        }
        .ms-announcement-viewport {
            flex: 1;
            overflow: hidden;
            white-space: nowrap;
            padding-right: 36px;
        }
        .ms-announcement-track {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            will-change: transform;
            animation: msTickerScroll 28s linear infinite;
        }
        .ms-announcement-bar:hover .ms-announcement-track {
            animation-play-state: paused;
        }
        .ms-announcement-item {
            display: inline-flex;
            align-items: center;
        }
        .ms-announcement-sep {
            display: inline-block;
            width: 26px;
            height: 1.5px;
            background: currentColor;
            opacity: 0.55;
            margin: 0 22px;
            vertical-align: middle;
        }
        .ms-announcement-close {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            width: 24px;
            height: 24px;
            border: 0;
            background: transparent;
            color: inherit;
            font-size: 18px;
            line-height: 1;
            cursor: pointer;
            opacity: 0.85;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 2;
        }
        .ms-announcement-close:hover { opacity: 1; }
        @keyframes msTickerScroll {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }

        /* Dynamic Navigation Submenus Bar (Below Search Bar) */
        .ms-submenus-nav {
            background: var(--ms-submenu-bg, #ffffff);
            color: var(--ms-submenu-fg, #1e293b);
            border-bottom: 1px solid rgba(15, 23, 42, 0.1);
            position: relative;
            z-index: 35;
        }
        .ms-submenus-inner {
            max-width: 1440px;
            margin: 0 auto;
            padding: 0 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 2px;
            flex-wrap: nowrap;
        }
        .ms-submenu-group {
            position: relative;
            display: inline-flex;
            align-items: center;
            flex-shrink: 0;
        }
        .ms-submenu-link {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 11px 10px;
            font-size: 13px;
            font-weight: 600;
            color: var(--ms-submenu-fg, #1e293b);
            text-decoration: none;
            white-space: nowrap;
            transition: color .2s ease;
            cursor: pointer;
            background: none;
            border: 0;
            font-family: inherit;
        }
        .ms-submenu-link::after {
            content: '';
            position: absolute;
            left: 10px;
            right: 10px;
            bottom: 4px;
            height: 2.5px;
            border-radius: 999px;
            background: var(--accent, #2563eb);
            transform: scaleX(0);
            transform-origin: center;
            transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.2s ease;
            opacity: 0;
            pointer-events: none;
        }
        .ms-submenu-group:hover > .ms-submenu-link,
        .ms-submenu-link:hover,
        .ms-submenu-link.is-active {
            color: var(--accent, #2563eb);
        }
        .ms-submenu-group:hover > .ms-submenu-link::after,
        .ms-submenu-link:hover::after,
        .ms-submenu-link.is-active::after {
            transform: scaleX(1);
            opacity: 1;
        }
        .ms-submenu-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            min-width: 200px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
            padding: 6px;
            display: none;
            z-index: 60;
        }
        .ms-submenu-group:hover > .ms-submenu-dropdown,
        .ms-submenu-group.is-open > .ms-submenu-dropdown {
            display: block;
        }
        .ms-submenu-child-link {
            display: block;
            padding: 9px 12px;
            font-size: 13px;
            font-weight: 500;
            color: #334155;
            text-decoration: none;
            border-radius: 6px;
            white-space: nowrap;
        }
        .ms-submenu-child-link:hover,
        .ms-submenu-child-link.is-active {
            background: #f1f5f9;
            color: var(--accent, #2563eb);
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .ms-submenus-inner {
                justify-content: flex-start;
                flex-wrap: nowrap;
                overflow-x: auto;
                scrollbar-width: none;
                padding: 0 12px;
                gap: 2px;
            }
            .ms-submenus-inner::-webkit-scrollbar { display: none; }
            .ms-submenu-link { padding: 10px 10px; font-size: 13px; }
        }

        /* Multi-Slide Full-Width Edge-to-Edge Hero Carousel */
        .ms-hero-slider-wrap {
            position: relative;
            width: 100%;
            max-width: 100%;
            overflow: hidden;
            margin: 0;
            padding: 0;
            background: #ffffff;
            line-height: 0;
            user-select: none;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);
        }
        .ms-hero-slider-track {
            position: relative;
            width: 100%;
            overflow: hidden;
            display: flex;
        }
        .ms-hero-slide {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.6s cubic-bezier(0.25, 1, 0.5, 1), visibility 0.6s cubic-bezier(0.25, 1, 0.5, 1);
            z-index: 1;
        }
        .ms-hero-slide.is-active {
            position: relative;
            opacity: 1;
            visibility: visible;
            z-index: 2;
        }
        .ms-hero-slide-link {
            display: block;
            width: 100%;
            text-decoration: none;
            line-height: 0;
        }
        .ms-hero-slide-img {
            width: 100%;
            height: var(--ms-hero-height, auto);
            aspect-ratio: var(--ms-hero-ratio, auto);
            display: block;
            object-fit: contain;
            object-position: center;
            background: #ffffff;
            border: none;
            margin: 0;
            padding: 0;
        }
        @media (max-width: 768px) {
            .ms-hero-slide-img {
                height: var(--ms-hero-mobile-height, var(--ms-hero-height, auto));
                aspect-ratio: var(--ms-hero-ratio, auto);
            }
        }
        .ms-hero-arrow {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.9);
            color: #0f172a;
            border: 1px solid rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 10;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.15);
            transition: all 0.2s ease;
            opacity: 0;
        }
        .ms-hero-slider-wrap:hover .ms-hero-arrow {
            opacity: 1;
        }
        .ms-hero-arrow:hover {
            background: #ffffff;
            transform: translateY(-50%) scale(1.08);
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.25);
        }
        .ms-hero-arrow-prev { left: 16px; }
        .ms-hero-arrow-next { right: 16px; }
        .ms-hero-dots {
            position: absolute;
            bottom: 12px;
            left: 0;
            right: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            z-index: 10;
        }
        .ms-hero-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.55);
            border: 1px solid rgba(0, 0, 0, 0.15);
            padding: 0;
            cursor: pointer;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.4);
            transition: all 0.25s ease;
        }
        .ms-hero-dot.is-active {
            background: #ffffff;
            width: 24px;
            border-radius: 6px;
        }
        @media (max-width: 768px) {
            .ms-hero-arrow {
                display: none;
            }
            .ms-hero-dots {
                bottom: 8px;
                gap: 6px;
            }
            .ms-hero-dot {
                width: 6px;
                height: 6px;
            }
            .ms-hero-dot.is-active {
                width: 16px;
            }
        }

        /* Smooth Scroll Entrance Animation for Top Trending Section */
        .ms-trending-section-wrap {
            opacity: 0;
            transform: translateY(42px);
            transition: opacity 0.85s cubic-bezier(0.16, 1, 0.3, 1), transform 0.85s cubic-bezier(0.16, 1, 0.3, 1);
            will-change: opacity, transform;
        }
        .ms-trending-section-wrap.ms-scroll-visible {
            opacity: 1;
            transform: translateY(0);
        }
        .ms-trending-section-wrap .ms-product-card {
            opacity: 0;
            transform: translateY(30px) scale(0.97);
            transition: opacity 0.75s cubic-bezier(0.16, 1, 0.3, 1), transform 0.75s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.3s ease;
        }
        .ms-trending-section-wrap.ms-scroll-visible .ms-product-card {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        .ms-trending-section-wrap.ms-scroll-visible .ms-product-card:nth-child(1) { transition-delay: 0.12s; }
        .ms-trending-section-wrap.ms-scroll-visible .ms-product-card:nth-child(2) { transition-delay: 0.22s; }
        .ms-trending-section-wrap.ms-scroll-visible .ms-product-card:nth-child(3) { transition-delay: 0.32s; }
        .ms-trending-section-wrap.ms-scroll-visible .ms-product-card:nth-child(4) { transition-delay: 0.42s; }
        .ms-trending-section-wrap.ms-scroll-visible .ms-product-card:nth-child(5) { transition-delay: 0.52s; }
        .ms-trending-section-wrap.ms-scroll-visible .ms-product-card:nth-child(6) { transition-delay: 0.62s; }
    </style>
</head>
<body class="ms-body ms-font-<?= e($fontSize) ?><?= (!empty($openCartDrawer) || !empty($openAccountDrawer)) ? ' ms-cart-lock' : '' ?>">
<div class="ms-app">
    <?php
    if (!$storeNotFound && $published && !empty($brand['show_announcement_bar'] ?? 1)):
        $annRaw = (string) ($brand['announcement_text'] ?? '');
        $annParts = array_values(array_filter(array_map('trim', preg_split('/\s*\|\s*|\r?\n/', $annRaw) ?: [])));
        if (!empty($annParts)):
            $annBg = (string) ($brand['announcement_bg_color'] ?? '#000000');
            $annFg = (string) ($brand['announcement_text_color'] ?? '#ffffff');
            ?>
            <div class="ms-announcement-bar" id="msAnnouncementBar" style="background:<?= e($annBg) ?>;color:<?= e($annFg) ?>;">
                <div class="ms-announcement-viewport">
                    <div class="ms-announcement-track">
                        <?php for ($dup = 0; $dup < 2; $dup++): ?>
                            <?php foreach ($annParts as $aPart): ?>
                                <span class="ms-announcement-item"><?= e($aPart) ?><span class="ms-announcement-sep" aria-hidden="true"></span></span>
                            <?php endforeach; ?>
                        <?php endfor; ?>
                    </div>
                </div>
                <button type="button" class="ms-announcement-close" aria-label="Close announcement" onclick="document.getElementById('msAnnouncementBar').style.display='none'">&times;</button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <header class="ms-top-nav">
        <div class="ms-top-container">
            <?php if ($storeNotFound): ?>
                <div class="ms-brand-left">
                    <span class="ms-initials">?</span>
                    <div class="ms-title">Store</div>
                </div>
            <?php else: ?>
                <a class="ms-brand-left" href="<?= e($homeUrl) ?>">
                    <?php if (!empty($brand['show_logo_header'])): ?>
                    <span class="<?= $brand['logo_path'] ? 'ms-logo' : 'ms-initials' ?>">
                        <?php if ($brand['logo_path']): ?>
                            <img src="<?= asset($brand['logo_path']) ?>" alt="<?= e($pageTitle) ?>">
                        <?php else: ?>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
                        <?php endif; ?>
                    </span>
                    <?php endif; ?>
                    <?php if (!empty($brand['show_name_with_logo'])): ?>
                    <span class="ms-title"><?= e($pageTitle) ?></span>
                    <?php endif; ?>
                </a>

                <form class="ms-search-wrap" method="get" action="<?= e($homeUrl) ?>" style="position:relative;flex:1 1 auto;max-width:560px;min-width:0;margin:0;">
                    <?php if (!store_is_on_custom_domain($storeBiz) && !empty($storeBiz['store_slug'])): ?>
                        <input type="hidden" name="slug" value="<?= e((string) $storeBiz['store_slug']) ?>">
                    <?php endif; ?>
                    <div class="ms-search-box" style="position:relative;width:100%;display:flex;align-items:center;">
                        <svg class="ms-search-icon" style="position:absolute;left:16px;color:#94a3b8;pointer-events:none;z-index:3;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7.2"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input class="ms-search" id="msSearchInput" type="search" name="q" value="<?= e(trim((string) ($_GET['q'] ?? ''))) ?>" style="width:100%;border:0;border-radius:999px;padding:10px 18px 10px 42px;font:inherit;font-size:14px;background:#ffffff;color:#0f172a;outline:none;position:relative;z-index:1;" autocomplete="off">
                        <div class="ms-search-placeholder" id="msSearchPlaceholder" aria-hidden="true" style="position:absolute;left:42px;right:18px;top:50%;transform:translateY(-50%);display:flex;align-items:center;pointer-events:none;z-index:2;font-size:14px;color:#94a3b8;white-space:nowrap;overflow:hidden;height:22px;">
                            <span class="ms-sp-prefix" style="font-weight:500;color:#94a3b8;flex-shrink:0;">Search by </span>
                            <span class="ms-sp-track" style="position:relative;display:inline-block;height:22px;overflow:hidden;vertical-align:middle;margin-left:2px;flex:1;min-width:0;">
                                <span class="ms-sp-word" id="msSearchWord" style="display:block;line-height:22px;font-weight:600;color:#475569;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">"<?= e($searchCategories[0] ?? 'items') ?>"</span>
                            </span>
                        </div>
                    </div>
                </form>

                <div class="ms-top-actions">
                    <?php if (!empty($brand['show_location'])):
                        $savedLoc = get_storefront_delivery_location($bid);
                        $locDisplay = !empty($savedLoc['display']) ? $savedLoc['display'] : (!empty($storeShopper['address']) ? $storeShopper['address'] : 'Set delivery location');
                        if (mb_strlen($locDisplay) > 28) {
                            $locDisplay = mb_substr($locDisplay, 0, 26) . '...';
                        }
                        ?>
                        <div class="ms-location-widget" id="msLocationToggle" style="cursor:pointer;" title="Set delivery location">
                            <span class="ms-location-sub">Delivery to <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><path d="M7 10l5 5 5-5z"/></svg></span>
                            <span class="ms-location-main" id="msLocationMainText"><?= e($locDisplay) ?></span>
                        </div>
                        <span class="ms-nav-divider" aria-hidden="true"></span>
                    <?php endif; ?>

                    <a class="ms-nav-item" href="<?= e($cartUrl) ?>" title="Cart" id="msCartToggle">
                        <span class="ms-nav-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 12H7L6 7z"/><path d="M9 7V6a3 3 0 0 1 6 0v1"/></svg>
                            <?php if ($cartCount > 0): ?>
                                <span class="ms-cart-badge"><?= (int) $cartCount ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="ms-nav-label">Cart</span>
                    </a>

                    <a class="ms-nav-item" href="#account" title="Account" id="msAccountToggle">
                        <span class="ms-nav-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9.2"/><circle cx="12" cy="10" r="3"/><path d="M6.8 18.2c1.4-2.2 3.2-3.2 5.2-3.2s3.8 1 5.2 3.2"/></svg>
                        </span>
                        <span class="ms-nav-label"><?= !empty($storeShopper) ? e(storefront_clean_person_name((string)($storeShopper['name'] ?? 'Account')) ?: 'Account') : 'Account' ?></span>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <?php
    $activeSubmenuId = !empty($_GET['submenu_id']) ? (int) $_GET['submenu_id'] : 0;
    $sfSubmenuTree = (!$storeNotFound && $published && !empty($brand['show_submenus'] ?? 1))
        ? get_storefront_submenu_tree($bid, true)
        : [];
    if (!empty($sfSubmenuTree)):
        $smNavBg = (string) ($brand['submenu_bg_color'] ?? '#ffffff');
        $smNavFg = (string) ($brand['submenu_text_color'] ?? '#1e293b');
        ?>
        <nav class="ms-submenus-nav" aria-label="Store Submenus" style="--ms-submenu-bg:<?= e($smNavBg) ?>;--ms-submenu-fg:<?= e($smNavFg) ?>;">
            <div class="ms-submenus-inner">
                <?php foreach ($sfSubmenuTree as $sm):
                    $smId = (int) $sm['id'];
                    $smHref = !empty($sm['link_url']) ? (string) $sm['link_url'] : public_store_url($storeBiz, 'home', ['submenu_id' => $smId]);
                    $hasKids = !empty($sm['children']);
                    $isChildActive = false;
                    if ($hasKids && $activeSubmenuId > 0) {
                        foreach ($sm['children'] as $ch) {
                            if ((int) $ch['id'] === $activeSubmenuId) {
                                $isChildActive = true;
                                break;
                            }
                        }
                    }
                    $isParentActive = ($activeSubmenuId === $smId) || $isChildActive;
                    ?>
                    <div class="ms-submenu-group<?= $hasKids ? ' ms-has-children' : '' ?>">
                        <a class="ms-submenu-link<?= $isParentActive ? ' is-active' : '' ?>" href="<?= e($smHref) ?>"<?= $hasKids ? ' onclick="if(window.innerWidth<=768){event.preventDefault();this.parentElement.classList.toggle(\'is-open\');}"' : '' ?>>
                            <span><?= e((string) $sm['name']) ?></span>
                            <?php if ($hasKids): ?>
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="6 9 12 15 18 9"/></svg>
                            <?php endif; ?>
                        </a>
                        <?php if ($hasKids): ?>
                            <div class="ms-submenu-dropdown">
                                <?php foreach ($sm['children'] as $ch):
                                    $chId = (int) $ch['id'];
                                    $chHref = !empty($ch['link_url']) ? (string) $ch['link_url'] : public_store_url($storeBiz, 'home', ['submenu_id' => $chId]);
                                    ?>
                                    <a class="ms-submenu-child-link<?= $activeSubmenuId === $chId ? ' is-active' : '' ?>" href="<?= e($chHref) ?>"><?= e((string) $ch['name']) ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </nav>
    <?php endif; ?>

    <?php 
    $heroSlides = [];
    if (!$storeNotFound && $published && $page === 'home' && $activeSubmenuId === 0 && !empty($brand['show_home_hero_banner'] ?? 1)) {
        for ($hI = 1; $hI <= 5; $hI++) {
            $imgField = $hI === 1 ? 'home_hero_banner' : 'home_hero_banner_' . $hI;
            $linkField = $hI === 1 ? 'home_hero_banner_link' : 'home_hero_banner_link_' . $hI;
            $imgPath = trim((string)($brand[$imgField] ?? ''));
            if (!empty($imgPath)) {
                $heroSlides[] = [
                    'image' => $imgPath,
                    'link' => trim((string)($brand[$linkField] ?? ''))
                ];
            }
        }
    }
    $heroAutoplay = !empty($brand['home_hero_autoplay'] ?? 1);
    $heroSpeed = max(1500, min(15000, (int)($brand['home_hero_autoplay_speed'] ?? 4000)));
    $heroSizeMode = (string)($brand['home_hero_banner_size'] ?? 'auto');
    $heroPresetHeights = ['small' => 220, 'medium' => 360, 'large' => 500, 'xl_768' => 768];
    if ($heroSizeMode === 'ratio_25_1') {
        $heroWrapStyle = '--ms-hero-ratio:2.5 / 1;--ms-hero-height:auto;--ms-hero-mobile-height:auto;';
    } else {
        $heroHeightPx = $heroSizeMode === 'auto'
            ? 0
            : ($heroPresetHeights[$heroSizeMode] ?? max(120, min(800, (int)($brand['home_hero_banner_height'] ?? 360))));
        $heroWrapStyle = $heroHeightPx > 0
            ? '--ms-hero-height:' . $heroHeightPx . 'px;--ms-hero-mobile-height:' . max(110, (int)round($heroHeightPx * 0.56)) . 'px;'
            : '';
    }
    ?>
    <?php if (!empty($heroSlides)): ?>
        <section class="ms-hero-slider-wrap" id="msHeroSlider" data-autoplay="<?= $heroAutoplay ? '1' : '0' ?>" data-speed="<?= (int)$heroSpeed ?>"<?= $heroWrapStyle !== '' ? ' style="' . $heroWrapStyle . '"' : '' ?>>
            <div class="ms-hero-slider-track" id="msHeroTrack">
                <?php foreach ($heroSlides as $sIdx => $hSlide): ?>
                    <div class="ms-hero-slide<?= $sIdx === 0 ? ' is-active' : '' ?>" data-slide="<?= $sIdx ?>">
                        <?php if (!empty($hSlide['link'])): ?>
                            <a href="<?= e($hSlide['link']) ?>" class="ms-hero-slide-link">
                                <img src="<?= asset($hSlide['image']) ?>" alt="<?= e($pageTitle) ?>" class="ms-hero-slide-img">
                            </a>
                        <?php else: ?>
                            <div class="ms-hero-slide-link">
                                <img src="<?= asset($hSlide['image']) ?>" alt="<?= e($pageTitle) ?>" class="ms-hero-slide-img">
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (count($heroSlides) > 1): ?>
                <button type="button" class="ms-hero-arrow ms-hero-arrow-prev" id="msHeroPrev" aria-label="Previous Slide">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
                </button>
                <button type="button" class="ms-hero-arrow ms-hero-arrow-next" id="msHeroNext" aria-label="Next Slide">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                </button>
                <div class="ms-hero-dots" id="msHeroDots">
                    <?php foreach ($heroSlides as $sIdx => $hSlide): ?>
                        <button type="button" class="ms-hero-dot<?= $sIdx === 0 ? ' is-active' : '' ?>" data-index="<?= $sIdx ?>" aria-label="Go to slide <?= $sIdx + 1 ?>"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <main class="ms-body-pad">
        <?php if ($storeNotFound): ?>
            <div class="ms-empty">This store URL was not found.</div>
        <?php elseif (!$published): ?>
            <div class="ms-empty"><?= e($pageTitle) ?> is closed right now.</div>
        <?php else: ?>
            <?php if (!empty($flashSuccess)): ?><div class="ms-alert ms-ok"><?= e($flashSuccess) ?></div><?php endif; ?>
            <?php if (!empty($flashWarning)): ?><div class="ms-alert" style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;padding:12px 16px;border-radius:10px;margin:12px 16px;font-size:14px;font-weight:600;"><?= e($flashWarning) ?></div><?php endif; ?>
            <?php if (!empty($flashError)): ?><div class="ms-alert ms-err"><?= e($flashError) ?></div><?php endif; ?>

            <?php if ($page === 'home'):
                $q = trim((string) ($_GET['q'] ?? ''));
                $catId = !empty($_GET['category_id']) ? (int) $_GET['category_id'] : null;
                $submenuId = !empty($_GET['submenu_id']) ? (int) $_GET['submenu_id'] : null;
                $activeSubmenuName = '';
                if ($submenuId) {
                    foreach (get_storefront_submenus($bid, true) as $smRow) {
                        if ((int) $smRow['id'] === $submenuId) {
                            $activeSubmenuName = (string) $smRow['name'];
                            break;
                        }
                    }
                }
                $categories = get_categories('', 'active', $bid);
                $products = get_products($q, $catId, 'active', '', $bid, '', true);
                if ($submenuId) {
                    $subProdIds = get_storefront_submenu_product_ids($bid, $submenuId);
                    $subProdLookup = array_flip($subProdIds);
                    $products = array_values(array_filter($products, static fn($p) => isset($subProdLookup[(int) ($p['id'] ?? 0)])));
                }

                if (!empty($brand['hide_out_of_stock'])) {
                    $products = array_values(array_filter($products, static fn($p) => (int) ($p['stock_quantity'] ?? 0) > 0));
                }
                $trendingProducts = get_storefront_trending_products($bid, 20);
                if (!empty($brand['hide_out_of_stock'])) {
                    $trendingProducts = array_values(array_filter($trendingProducts, static fn($p) => (int) ($p['stock_quantity'] ?? 0) > 0));
                }
                $categories = storefront_visible_categories($categories, $brand);
                $homeSections = storefront_home_sections($brand);
                $catCols = max(2, min(4, (int) ($brand['category_columns'] ?? 2)));
                ?>

                <?php foreach ($homeSections as $homeSec): ?>
                <?php if ($homeSec === 'banner' && !empty($brand['show_banner']) && $q === '' && !$catId && !$submenuId): ?>
                    <?php if (!empty($brand['show_banner_section_name'])): ?>
                        <div id="msBannersSectionName" class="ms-sec-title"><?= e($brand['banner_section_name'] ?: 'Banners') ?></div>
                    <?php endif; ?>
                    <div class="ms-banners-carousel-wrap" id="msBannersWrapper">
                        <button type="button" class="ms-banner-arrow ms-banner-prev" id="msBannerPrev" onclick="sfBannerMove(-1)" aria-label="Previous">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
                        </button>

                        <div class="ms-banners-grid" id="msBanners">
                            <!-- Banner 1: Merchant Custom / Default Banner -->
                            <?php
                            $b1Bg = !empty($brand['banner_bg_color']) ? $brand['banner_bg_color'] : '';
                            $b1Txt = !empty($brand['banner_text_color']) ? $brand['banner_text_color'] : '';
                            $b1Style = '';
                            if ($b1Bg) $b1Style .= 'background:' . e($b1Bg) . ';';
                            if ($b1Txt) $b1Style .= 'color:' . e($b1Txt) . ';';
                            ?>
                            <div class="ms-banner-card ms-banner-1" style="<?= $b1Style ?>" data-slide="0">
                                <div class="ms-banner-info" style="<?= $b1Txt ? 'color:' . e($b1Txt) . ';' : '' ?>">
                                    <?php
                                    $bTitle = trim((string)($brand['banner_title'] ?? ''));
                                    $bSub = trim((string)($brand['banner_subtitle'] ?? ''));
                                    ?>
                                    <?php if ($bTitle !== ''): ?>
                                        <div class="ms-banner-title"><?= nl2br(e($bTitle)) ?></div>
                                    <?php else: ?>
                                        <div class="ms-banner-title">We're online now!</div>
                                    <?php endif; ?>
                                    <?php if ($bSub !== ''): ?>
                                        <div class="ms-banner-sub"><?= nl2br(e($bSub)) ?></div>
                                    <?php else: ?>
                                        <div class="ms-banner-sub">Stay at home and<br>shop online.</div>
                                    <?php endif; ?>
                                </div>
                                <div class="ms-banner-art">
                                    <?php if (!empty($brand['banner_image']) && store_logo_file_exists((string) $brand['banner_image'])): ?>
                                        <img src="<?= asset($brand['banner_image']) ?>" alt="Banner" style="max-width:100%;max-height:100%;object-fit:contain;">
                                    <?php else: ?>
                                    <svg viewBox="0 0 160 135" width="100%" height="100%" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="20" cy="30" r="1.5" fill="#ffffff" opacity="0.8"/>
                                        <circle cx="140" cy="20" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="35" cy="110" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="150" cy="100" r="1.5" fill="#ffffff" opacity="0.6"/>

                                        <ellipse cx="80" cy="120" rx="60" ry="12" fill="#00695c" opacity="0.6"/>

                                        <g transform="translate(48, 12)">
                                            <rect x="0" y="0" width="56" height="105" rx="8" fill="#1e293b"/>
                                            <rect x="2.5" y="2.5" width="51" height="100" rx="6" fill="#ffffff"/>
                                            
                                            <g transform="translate(0, 8)">
                                                <path d="M-2 0 L58 0 L54 18 L2 18 Z" fill="#fb7185"/>
                                                <path d="M7 0 L19 0 L17 18 L5 18 Z" fill="#ffffff"/>
                                                <path d="M29 0 L41 0 L39 18 L27 18 Z" fill="#ffffff"/>
                                                <path d="M51 0 L58 0 L54 18 L47 18 Z" fill="#ffffff"/>
                                                <circle cx="6" cy="18" r="5" fill="#fb7185"/>
                                                <circle cx="17" cy="18" r="5" fill="#ffffff"/>
                                                <circle cx="28" cy="18" r="5" fill="#fb7185"/>
                                                <circle cx="39" cy="18" r="5" fill="#ffffff"/>
                                                <circle cx="50" cy="18" r="5" fill="#fb7185"/>
                                            </g>
                                            
                                            <rect x="6" y="38" width="18" height="18" rx="3" fill="#f1f5f9"/>
                                            <rect x="28" y="38" width="18" height="18" rx="3" fill="#f1f5f9"/>
                                            <rect x="6" y="60" width="18" height="18" rx="3" fill="#f1f5f9"/>
                                            <rect x="28" y="60" width="18" height="18" rx="3" fill="#f1f5f9"/>

                                            <g transform="translate(11, 84)">
                                                <rect x="0" y="0" width="34" height="13" rx="6.5" fill="#e11d48"/>
                                                <text x="17" y="9.5" fill="#ffffff" font-size="6.5" font-weight="900" text-anchor="middle" font-family="sans-serif">ORDER!</text>
                                            </g>
                                        </g>

                                        <g transform="translate(26, 26)">
                                            <path d="M10 0 C4.5 0 0 4.5 0 10 C0 17 10 24 10 24 C10 24 20 17 20 10 C20 4.5 15.5 0 10 0 Z" fill="#e11d48"/>
                                            <circle cx="10" cy="9" r="4" fill="#ffffff"/>
                                        </g>

                                        <g transform="translate(100, 10) rotate(8)">
                                            <path d="M12 0 L32 6 L20 15 L0 9 Z" fill="#f59e0b"/>
                                            <path d="M0 9 L20 15 L20 32 L0 26 Z" fill="#d97706"/>
                                            <path d="M20 15 L32 6 L32 23 L20 32 Z" fill="#b45309"/>
                                            <path d="M6 11 L14 13 L14 29 L6 27 Z" fill="#fef3c7" opacity="0.6"/>
                                        </g>

                                        <g transform="translate(24, 60)">
                                            <circle cx="9" cy="9" r="9" fill="#fbbf24"/>
                                            <circle cx="6" cy="7" r="1.2" fill="#1e293b"/>
                                            <circle cx="12" cy="7" r="1.2" fill="#1e293b"/>
                                            <path d="M6 11 Q9 15 12 11" stroke="#1e293b" stroke-width="1.2" stroke-linecap="round" fill="none"/>
                                        </g>

                                        <g transform="translate(112, 54)">
                                            <circle cx="8" cy="8" r="8" fill="#fb7185"/>
                                            <path d="M8 12.5 L3.5 8 C2.2 6.7 2.2 4.5 3.5 3.2 C4.8 1.9 7 1.9 8.3 3.2 L8 3.5 L8.7 3.2 C10 1.9 12.2 1.9 13.5 3.2 C14.8 4.5 14.8 6.7 13.5 8 Z" fill="#ffffff" transform="scale(0.8) translate(1, 1)"/>
                                        </g>

                                        <g transform="translate(94, 48)">
                                            <circle cx="18" cy="10" r="8" fill="#fed7aa"/>
                                            <path d="M12 8 C12 2, 24 2, 26 8 C26 5, 23 3, 19 3 C15 3, 12 5, 12 8 Z" fill="#0f172a"/>
                                            <circle cx="14" cy="9" r="1" fill="#0f172a"/>
                                            <path d="M8 20 C8 16, 26 16, 26 20 L30 38 L4 38 Z" fill="#fda4af"/>
                                            <path d="M4 38 L30 38 L34 68 L18 68 L14 50 L-2 50 L-2 42 Z" fill="#312e81"/>
                                            <path d="M8 24 L-4 32 L-2 36 L10 28 Z" fill="#fda4af"/>
                                            <rect x="-8" y="28" width="6" height="10" rx="1.5" fill="#0f172a" transform="rotate(-15)"/>
                                        </g>
                                    </svg>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Banner 2: Start Shopping -->
                            <?php
                            $b2Bg = !empty($brand['banner_2_bg_color']) ? $brand['banner_2_bg_color'] : '';
                            $b2Txt = !empty($brand['banner_2_text_color']) ? $brand['banner_2_text_color'] : '';
                            $b2Style = '';
                            if ($b2Bg) $b2Style .= 'background:' . e($b2Bg) . ';';
                            if ($b2Txt) $b2Style .= 'color:' . e($b2Txt) . ';';
                            ?>
                            <div class="ms-banner-card ms-banner-2" style="<?= $b2Style ?>" data-slide="1">
                                <div class="ms-banner-info" style="<?= $b2Txt ? 'color:' . e($b2Txt) . ';' : '' ?>">
                                    <?php
                                    $b2Tag = trim((string)($brand['banner_2_tag'] ?? ''));
                                    $b2Title = trim((string)($brand['banner_2_title'] ?? ''));
                                    $b2Sub = trim((string)($brand['banner_2_subtitle'] ?? ''));
                                    ?>
                                    <div class="ms-banner-tag" style="<?= $b2Txt ? 'color:' . e($b2Txt) . ';' : '' ?>"><?= e($b2Tag !== '' ? $b2Tag : 'Best deal,') ?></div>
                                    <div class="ms-banner-title"><?= nl2br(e($b2Title !== '' ? $b2Title : 'Start Shopping')) ?></div>
                                    <div class="ms-banner-sub"><?= nl2br(e($b2Sub !== '' ? $b2Sub : 'and discover the best deals!')) ?></div>
                                </div>
                                <div class="ms-banner-art">
                                    <svg viewBox="0 0 160 135" width="100%" height="100%" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="18" cy="24" r="1.5" fill="#ffffff" opacity="0.8"/>
                                        <circle cx="145" cy="22" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="28" cy="115" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="152" cy="98" r="1.5" fill="#ffffff" opacity="0.6"/>

                                        <ellipse cx="95" cy="118" rx="55" ry="12" fill="#1d4ed8" opacity="0.5"/>

                                        <g transform="translate(98, 12)">
                                            <circle cx="14" cy="14" r="14" fill="#ffffff" opacity="0.95"/>
                                            <path d="M10 13 L10 20 L7 20 C6.4 20 6 19.6 6 19 L6 14 C6 13.4 6.4 13 7 13 Z" fill="#3b82f6"/>
                                            <path d="M11 13 L15 6 C15.5 5 17 5.5 17 7 L17 11 L21 11 C22.1 11 23 11.9 23 13 L21 19 C20.7 19.6 20.1 20 19.5 20 L11 20 Z" fill="#3b82f6"/>
                                        </g>

                                        <g transform="translate(68, 22)">
                                            <rect x="0" y="0" width="22" height="18" rx="6" fill="#f43f5e"/>
                                            <path d="M11 15 L7 19 L9 15 Z" fill="#f43f5e"/>
                                            <path d="M11 12.5 L7.5 9 C6.5 8 6.5 6.4 7.5 5.4 C8.5 4.4 10.1 4.4 11.1 5.4 L11 5.6 L11.5 5.4 C12.5 4.4 14.1 4.4 15.1 5.4 C16.1 6.4 16.1 8 15.1 9 Z" fill="#ffffff" transform="scale(0.85) translate(2, 1)"/>
                                        </g>

                                        <g transform="translate(48, 48) rotate(-12)">
                                            <rect x="0" y="0" width="16" height="24" rx="3" fill="#a855f7"/>
                                            <circle cx="8" cy="5" r="2" fill="#1e60d5"/>
                                            <text x="8" y="18" fill="#ffffff" font-size="9" font-weight="900" text-anchor="middle" font-family="sans-serif">%</text>
                                        </g>

                                        <g transform="translate(130, 48)">
                                            <circle cx="10" cy="10" r="10" fill="#22c55e"/>
                                            <polyline points="6 10 9 13 14 7" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                                        </g>

                                        <g transform="translate(74, 46)">
                                            <path d="M14 18 C14 2, 28 2, 28 18" fill="none" stroke="#fef3c7" stroke-width="2.5" stroke-linecap="round"/>
                                            <path d="M4 18 L38 18 L34 68 L6 68 Z" fill="#e09f67"/>
                                            <path d="M4 18 L38 18 L36 24 L5 24 Z" fill="#c8834c"/>
                                            <path d="M38 18 L50 24 L46 74 L34 68 Z" fill="#b45309"/>
                                            <line x1="20" y1="24" x2="20" y2="68" stroke="#c8834c" stroke-width="1.2" opacity="0.6"/>
                                        </g>

                                        <g transform="translate(52, 60)">
                                            <path d="M10 14 C10 2, 20 2, 20 14" fill="none" stroke="#fef3c7" stroke-width="2" stroke-linecap="round"/>
                                            <path d="M2 14 L28 14 L25 54 L4 54 Z" fill="#f2b279"/>
                                            <path d="M2 14 L28 14 L26 19 L3 19 Z" fill="#d97706"/>
                                            <path d="M28 14 L36 18 L33 58 L25 54 Z" fill="#b45309"/>
                                        </g>

                                        <g transform="translate(108, 66)">
                                            <path d="M8 10 C8 0, 16 0, 16 10" fill="none" stroke="#fef3c7" stroke-width="1.8" stroke-linecap="round"/>
                                            <path d="M2 10 L22 10 L20 44 L3 44 Z" fill="#e09f67"/>
                                            <path d="M2 10 L22 10 L21 14 L3 14 Z" fill="#c8834c"/>
                                            <path d="M22 10 L28 14 L26 48 L20 44 Z" fill="#a16207"/>
                                        </g>
                                    </svg>
                                </div>
                            </div>

                            <!-- Banner 3: Order with Ease, Receive with Speed -->
                            <?php
                            $b3Bg = !empty($brand['banner_3_bg_color']) ? $brand['banner_3_bg_color'] : '';
                            $b3Txt = !empty($brand['banner_3_text_color']) ? $brand['banner_3_text_color'] : '';
                            $b3Style = '';
                            if ($b3Bg) $b3Style .= 'background:' . e($b3Bg) . ';';
                            if ($b3Txt) $b3Style .= 'color:' . e($b3Txt) . ';';
                            ?>
                            <div class="ms-banner-card ms-banner-3" style="<?= $b3Style ?>" data-slide="2">
                                <div class="ms-banner-info" style="<?= $b3Txt ? 'color:' . e($b3Txt) . ';' : '' ?>">
                                    <?php
                                    $b3Tag = trim((string)($brand['banner_3_tag'] ?? ''));
                                    $b3Title = trim((string)($brand['banner_3_title'] ?? ''));
                                    $b3Sub = trim((string)($brand['banner_3_subtitle'] ?? ''));
                                    ?>
                                    <div class="ms-banner-tag" style="font-size:16px;<?= $b3Txt ? 'color:' . e($b3Txt) . ';' : '' ?>"><?= e($b3Tag !== '' ? $b3Tag : 'Order') ?></div>
                                    <div class="ms-banner-title" style="font-style:italic;"><?= nl2br(e($b3Title !== '' ? $b3Title : 'with Ease')) ?></div>
                                    <div class="ms-banner-sub" style="margin-top:6px;font-weight:600;"><?= nl2br(e($b3Sub !== '' ? $b3Sub : 'with Speed')) ?></div>
                                </div>
                                <div class="ms-banner-art">
                                    <svg viewBox="0 0 160 135" width="100%" height="100%" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="22" cy="25" r="1.5" fill="#ffffff" opacity="0.8"/>
                                        <circle cx="145" cy="18" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="30" cy="115" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="150" cy="105" r="1.5" fill="#ffffff" opacity="0.6"/>

                                        <path d="M40 35 C40 25, 60 25, 65 35 C70 28, 85 28, 90 35 C95 30, 110 30, 115 35 L120 45 L35 45 Z" fill="#ffffff" opacity="0.12"/>
                                        <path d="M80 85 C80 75, 100 75, 105 85 C110 78, 125 78, 130 85 L135 95 L75 95 Z" fill="#ffffff" opacity="0.12"/>

                                        <g transform="translate(118, 48)">
                                            <path d="M7 0 C3.1 0 0 3.1 0 7 C0 12 7 17 7 17 C7 17 14 12 14 7 C14 3.1 10.9 0 7 0 Z" fill="#ef4444"/>
                                            <circle cx="7" cy="6" r="2.8" fill="#ffffff"/>
                                        </g>
                                        <g transform="translate(142, 78) scale(0.85)">
                                            <path d="M7 0 C3.1 0 0 3.1 0 7 C0 12 7 17 7 17 C7 17 14 12 14 7 C14 3.1 10.9 0 7 0 Z" fill="#ef4444"/>
                                            <circle cx="7" cy="6" r="2.8" fill="#ffffff"/>
                                        </g>

                                        <g transform="translate(25, 15) rotate(-10)">
                                            <path d="M0 12 C-8 4, -18 8, -20 18 C-16 18, -12 22, -6 18 Z" fill="#ffffff" opacity="0.95"/>
                                            <path d="M22 6 C28 0, 38 2, 42 12 C38 13, 34 18, 28 14 Z" fill="#ffffff" opacity="0.95"/>
                                            <path d="M10 0 L24 6 L14 14 L0 8 Z" fill="#fbbf24"/>
                                            <path d="M0 8 L14 14 L14 26 L0 20 Z" fill="#d97706"/>
                                            <path d="M14 14 L24 6 L24 18 L14 26 Z" fill="#b45309"/>
                                            <line x1="-8" y1="24" x2="-2" y2="22" stroke="#ffffff" stroke-width="1.8" stroke-linecap="round" opacity="0.7"/>
                                        </g>

                                        <g transform="translate(85, 26)">
                                            <g transform="translate(-18, 12)">
                                                <path d="M18 10 C8 -2, -6 0, -12 14 C-4 15, 2 22, 10 18 C14 22, 18 18, 18 10 Z" fill="#ffffff"/>
                                                <path d="M6 10 C0 4, -8 6, -10 14" stroke="#e2e8f0" stroke-width="1.2" fill="none"/>
                                            </g>
                                            <g transform="translate(36, 4)">
                                                <path d="M0 14 C10 0, 26 2, 32 16 C24 17, 18 24, 10 20 C6 24, 2 20, 0 14 Z" fill="#ffffff"/>
                                                <path d="M14 12 C20 6, 28 8, 30 16" stroke="#e2e8f0" stroke-width="1.2" fill="none"/>
                                            </g>
                                            <path d="M18 0 L42 8 L24 20 L0 12 Z" fill="#fbbf24"/>
                                            <path d="M0 12 L24 20 L24 44 L0 36 Z" fill="#d97706"/>
                                            <path d="M24 20 L42 8 L42 32 L24 44 Z" fill="#b45309"/>
                                            <path d="M9 6 L21 10 L21 34 L9 30 Z" fill="#ffffff" opacity="0.5"/>
                                        </g>

                                        <g transform="translate(68, 76) rotate(6)">
                                            <path d="M0 10 C-8 2, -18 4, -20 14 C-14 15, -10 19, -4 15 Z" fill="#ffffff" opacity="0.95"/>
                                            <path d="M22 6 C30 0, 38 2, 42 12 C36 13, 32 18, 26 14 Z" fill="#ffffff" opacity="0.95"/>
                                            <path d="M10 0 L24 6 L14 14 L0 8 Z" fill="#fbbf24"/>
                                            <path d="M0 8 L14 14 L14 26 L0 20 Z" fill="#d97706"/>
                                            <path d="M14 14 L24 6 L24 18 L14 26 Z" fill="#b45309"/>
                                            <line x1="-10" y1="22" x2="-4" y2="20" stroke="#ffffff" stroke-width="1.6" stroke-linecap="round" opacity="0.7"/>
                                        </g>
                                    </svg>
                                </div>
                            </div>

                            <!-- Banner 4: Special Offer / Super Savings -->
                            <?php
                            $b4Bg = !empty($brand['banner_4_bg_color']) ? $brand['banner_4_bg_color'] : '';
                            $b4Txt = !empty($brand['banner_4_text_color']) ? $brand['banner_4_text_color'] : '';
                            $b4Style = '';
                            if ($b4Bg) $b4Style .= 'background:' . e($b4Bg) . ';';
                            if ($b4Txt) $b4Style .= 'color:' . e($b4Txt) . ';';
                            ?>
                            <div class="ms-banner-card ms-banner-4" style="<?= $b4Style ?>" data-slide="3">
                                <div class="ms-banner-info" style="<?= $b4Txt ? 'color:' . e($b4Txt) . ';' : '' ?>">
                                    <?php
                                    $b4Tag = trim((string)($brand['banner_4_tag'] ?? ''));
                                    $b4Title = trim((string)($brand['banner_4_title'] ?? ''));
                                    $b4Sub = trim((string)($brand['banner_4_subtitle'] ?? ''));
                                    ?>
                                    <div class="ms-banner-tag" style="<?= $b4Txt ? 'color:' . e($b4Txt) . ';' : '' ?>"><?= e($b4Tag !== '' ? $b4Tag : 'Special Offer,') ?></div>
                                    <div class="ms-banner-title"><?= nl2br(e($b4Title !== '' ? $b4Title : 'Super Savings')) ?></div>
                                    <div class="ms-banner-sub"><?= nl2br(e($b4Sub !== '' ? $b4Sub : 'Get exclusive discounts today!')) ?></div>
                                </div>
                                <div class="ms-banner-art">
                                    <svg viewBox="0 0 160 135" width="100%" height="100%" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="20" cy="25" r="1.5" fill="#ffffff" opacity="0.8"/>
                                        <circle cx="140" cy="18" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="25" cy="115" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="148" cy="100" r="1.5" fill="#ffffff" opacity="0.6"/>

                                        <ellipse cx="85" cy="118" rx="55" ry="12" fill="#c2410c" opacity="0.4"/>

                                        <g transform="translate(55, 38)">
                                            <rect x="0" y="20" width="60" height="56" rx="6" fill="#f59e0b"/>
                                            <rect x="-4" y="10" width="68" height="15" rx="4" fill="#fbbf24"/>
                                            <rect x="25" y="10" width="10" height="66" fill="#ef4444"/>
                                            <rect x="-4" y="15" width="68" height="6" fill="#ef4444"/>
                                            
                                            <path d="M30 10 C20 -6, 8 2, 26 10 Z" fill="#ef4444"/>
                                            <path d="M30 10 C40 -6, 52 2, 34 10 Z" fill="#ef4444"/>
                                            <circle cx="30" cy="10" r="4.5" fill="#b91c1c"/>
                                        </g>

                                        <g transform="translate(18, 26) rotate(-15)">
                                            <polygon points="18,0 23,11 35,13 26,22 28,34 18,28 8,34 10,22 1,13 13,11" fill="#fef08a"/>
                                            <text x="18" y="21" fill="#b45309" font-size="9" font-weight="900" text-anchor="middle" font-family="sans-serif">%</text>
                                        </g>

                                        <g transform="translate(112, 28) rotate(12)">
                                            <path d="M0 0 L18 0 L28 10 L10 10 Z" fill="#ef4444"/>
                                            <rect x="0" y="0" width="22" height="16" rx="3" fill="#f43f5e"/>
                                            <circle cx="6" cy="8" r="2.5" fill="#ffffff"/>
                                            <text x="14" y="12" fill="#ffffff" font-size="7.5" font-weight="800" font-family="sans-serif">SALE</text>
                                        </g>
                                        
                                        <path d="M35 85 L37 91 L43 93 L37 95 L35 101 L33 95 L27 93 L33 91 Z" fill="#ffffff" opacity="0.85"/>
                                        <path d="M125 75 L126.5 80 L131.5 81.5 L126.5 83 L125 88 L123.5 83 L118.5 81.5 L123.5 80 Z" fill="#ffffff" opacity="0.85"/>
                                    </svg>
                                </div>
                            </div>

                            <!-- Banner 5: Fresh Deals / Top Quality Picks -->
                            <?php
                            $b5Bg = !empty($brand['banner_5_bg_color']) ? $brand['banner_5_bg_color'] : '';
                            $b5Txt = !empty($brand['banner_5_text_color']) ? $brand['banner_5_text_color'] : '';
                            $b5Style = '';
                            if ($b5Bg) $b5Style .= 'background:' . e($b5Bg) . ';';
                            if ($b5Txt) $b5Style .= 'color:' . e($b5Txt) . ';';
                            ?>
                            <div class="ms-banner-card ms-banner-5" style="<?= $b5Style ?>" data-slide="4">
                                <div class="ms-banner-info" style="<?= $b5Txt ? 'color:' . e($b5Txt) . ';' : '' ?>">
                                    <?php
                                    $b5Tag = trim((string)($brand['banner_5_tag'] ?? ''));
                                    $b5Title = trim((string)($brand['banner_5_title'] ?? ''));
                                    $b5Sub = trim((string)($brand['banner_5_subtitle'] ?? ''));
                                    ?>
                                    <div class="ms-banner-tag" style="<?= $b5Txt ? 'color:' . e($b5Txt) . ';' : '' ?>"><?= e($b5Tag !== '' ? $b5Tag : 'Fresh Deals,') ?></div>
                                    <div class="ms-banner-title"><?= nl2br(e($b5Title !== '' ? $b5Title : 'Top Quality Picks')) ?></div>
                                    <div class="ms-banner-sub"><?= nl2br(e($b5Sub !== '' ? $b5Sub : 'Handpicked best products for you.')) ?></div>
                                </div>
                                <div class="ms-banner-art">
                                    <svg viewBox="0 0 160 135" width="100%" height="100%" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="24" cy="22" r="1.5" fill="#ffffff" opacity="0.8"/>
                                        <circle cx="142" cy="20" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="28" cy="112" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="150" cy="95" r="1.5" fill="#ffffff" opacity="0.6"/>

                                        <ellipse cx="88" cy="118" rx="55" ry="12" fill="#0e7490" opacity="0.4"/>

                                        <g transform="translate(48, 20)">
                                            <path d="M35 0 L68 12 C68 45, 35 68, 35 68 C35 68, 2 45, 2 12 Z" fill="#0891b2"/>
                                            <path d="M35 4 L64 15 C64 42, 35 63, 35 63 C35 63, 6 42, 6 15 Z" fill="#06b6d4"/>
                                            
                                            <polygon points="35,16 40,27 52,29 43,38 45,50 35,44 25,50 27,38 18,29 30,27" fill="#facc15"/>
                                            <polygon points="35,21 38,29 47,30 40,37 42,46 35,41 28,46 30,37 23,30 32,29" fill="#fef08a"/>
                                        </g>

                                        <g transform="translate(98, 54)">
                                            <circle cx="15" cy="15" r="15" fill="#10b981"/>
                                            <circle cx="15" cy="15" r="12" fill="#34d399"/>
                                            <polyline points="9 15 13 19 21 11" stroke="#ffffff" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
                                        </g>

                                        <g transform="translate(20, 52)">
                                            <circle cx="12" cy="12" r="12" fill="#ffffff" opacity="0.2"/>
                                            <path d="M6 14 Q12 6 18 14" stroke="#ffffff" stroke-width="2" fill="none" stroke-linecap="round"/>
                                            <circle cx="12" cy="12" r="4" fill="#ffffff"/>
                                        </g>
                                    </svg>
                                </div>
                            </div>

                            <!-- Banner 6: Fast & Reliable / Express Delivery -->
                            <?php
                            $b6Bg = !empty($brand['banner_6_bg_color']) ? $brand['banner_6_bg_color'] : '';
                            $b6Txt = !empty($brand['banner_6_text_color']) ? $brand['banner_6_text_color'] : '';
                            $b6Style = '';
                            if ($b6Bg) $b6Style .= 'background:' . e($b6Bg) . ';';
                            if ($b6Txt) $b6Style .= 'color:' . e($b6Txt) . ';';
                            ?>
                            <div class="ms-banner-card ms-banner-6" style="<?= $b6Style ?>" data-slide="5">
                                <div class="ms-banner-info" style="<?= $b6Txt ? 'color:' . e($b6Txt) . ';' : '' ?>">
                                    <?php
                                    $b6Tag = trim((string)($brand['banner_6_tag'] ?? ''));
                                    $b6Title = trim((string)($brand['banner_6_title'] ?? ''));
                                    $b6Sub = trim((string)($brand['banner_6_subtitle'] ?? ''));
                                    ?>
                                    <div class="ms-banner-tag" style="<?= $b6Txt ? 'color:' . e($b6Txt) . ';' : '' ?>"><?= e($b6Tag !== '' ? $b6Tag : 'Fast & Reliable,') ?></div>
                                    <div class="ms-banner-title"><?= nl2br(e($b6Title !== '' ? $b6Title : 'Express Delivery')) ?></div>
                                    <div class="ms-banner-sub"><?= nl2br(e($b6Sub !== '' ? $b6Sub : 'Direct to your doorstep quickly.')) ?></div>
                                </div>
                                <div class="ms-banner-art">
                                    <svg viewBox="0 0 160 135" width="100%" height="100%" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="20" cy="20" r="1.5" fill="#ffffff" opacity="0.8"/>
                                        <circle cx="140" cy="22" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="25" cy="115" r="1.5" fill="#ffffff" opacity="0.7"/>
                                        <circle cx="152" cy="100" r="1.5" fill="#ffffff" opacity="0.6"/>

                                        <ellipse cx="80" cy="120" rx="60" ry="12" fill="#581c87" opacity="0.4"/>

                                        <g transform="translate(30, 42)">
                                            <rect x="0" y="10" width="58" height="42" rx="4" fill="#a855f7"/>
                                            <rect x="4" y="14" width="50" height="34" rx="2" fill="#9333ea"/>
                                            
                                            <polygon points="32,18 20,33 29,33 24,45 38,30 29,30" fill="#facc15"/>

                                            <path d="M58 22 L76 22 L86 36 L86 52 L58 52 Z" fill="#c084fc"/>
                                            <path d="M62 26 L74 26 L80 36 L62 36 Z" fill="#e9d5ff"/>
                                            <rect x="80" y="42" width="6" height="5" rx="1.5" fill="#facc15"/>

                                            <circle cx="18" cy="54" r="10" fill="#1e1b4b"/>
                                            <circle cx="18" cy="54" r="4" fill="#cbd5e1"/>
                                            <circle cx="70" cy="54" r="10" fill="#1e1b4b"/>
                                            <circle cx="70" cy="54" r="4" fill="#cbd5e1"/>
                                        </g>

                                        <g transform="translate(8, 56)">
                                            <line x1="0" y1="0" x2="16" y2="0" stroke="#ffffff" stroke-width="2.5" stroke-linecap="round" opacity="0.9"/>
                                            <line x1="6" y1="8" x2="18" y2="8" stroke="#ffffff" stroke-width="2.5" stroke-linecap="round" opacity="0.8"/>
                                            <line x1="2" y1="16" x2="14" y2="16" stroke="#ffffff" stroke-width="2" stroke-linecap="round" opacity="0.7"/>
                                        </g>

                                        <g transform="translate(122, 24)">
                                            <path d="M10 0 C4.5 0 0 4.5 0 10 C0 17 10 24 10 24 C10 24 20 17 20 10 C20 4.5 15.5 0 10 0 Z" fill="#ef4444"/>
                                            <circle cx="10" cy="9" r="4" fill="#ffffff"/>
                                        </g>
                                    </svg>
                                </div>
                            </div>
                        </div>

                        <button type="button" class="ms-banner-arrow ms-banner-next" id="msBannerNext" onclick="sfBannerMove(1)" aria-label="Next">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
                        </button>

                        <div class="ms-banner-dots" id="msBannerDots">
                            <span class="ms-banner-dot is-active" onclick="sfBannerGoTo(0)"></span>
                            <span class="ms-banner-dot" onclick="sfBannerGoTo(1)"></span>
                            <span class="ms-banner-dot" onclick="sfBannerGoTo(2)"></span>
                            <span class="ms-banner-dot" onclick="sfBannerGoTo(3)"></span>
                            <span class="ms-banner-dot" onclick="sfBannerGoTo(4)"></span>
                            <span class="ms-banner-dot" onclick="sfBannerGoTo(5)"></span>
                        </div>
                    </div>

                <?php elseif ($homeSec === 'category' && $brand['show_categories'] && $categories && $q === '' && !$submenuId): ?>
                    <div id="msCategories" class="ms-sec-title"><?= e($brand['category_section_name'] ?: 'All Categories') ?></div>
                    <div class="ms-cat-grid">
                        <?php foreach ($categories as $cat):
                            $catUrl = public_store_url($storeBiz, 'home', ['category_id' => (int) $cat['id']]);
                            $thumb = !empty($cat['image_path']) ? (string) $cat['image_path'] : '';
                            $isCatActive = ((int)$catId === (int)$cat['id']);
                            ?>
                            <a class="ms-cat-card<?= $isCatActive ? ' ms-cat-active' : '' ?>" href="<?= e($catUrl) ?>">
                                <div class="ms-cat-img-box">
                                    <?php if ($thumb): ?>
                                        <img src="<?= asset($thumb) ?>" alt="<?= e((string) $cat['name']) ?>">
                                    <?php else: ?>
                                        <svg width="48" height="40" viewBox="0 0 24 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <circle cx="12" cy="5" r="2.2" fill="#cbd5e1"/>
                                            <path d="M3.2 16.5 L7.8 9.5 C8.3 8.8 9.3 8.8 9.8 9.5 L12.5 13.5 L14.2 11 C14.7 10.3 15.7 10.3 16.2 11 L20.8 16.5 C21.4 17.3 20.8 18.5 19.8 18.5 L4.2 18.5 C3.2 18.5 2.6 17.3 3.2 16.5 Z" fill="#cbd5e1"/>
                                        </svg>
                                    <?php endif; ?>
                                </div>
                                <div class="ms-cat-title"><?= e((string) $cat['name']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($homeSec === 'trending' && !empty($brand['show_trending_items']) && $trendingProducts && $q === '' && !$catId && !$submenuId): ?>
                    <?php
                    $trendBg = !empty($brand['trending_bg_color']) && $brand['trending_bg_color'] !== '#ffffff' ? $brand['trending_bg_color'] : '';
                    $trendTxt = !empty($brand['trending_text_color']) && $brand['trending_text_color'] !== '#000000' ? $brand['trending_text_color'] : '';
                    $trendStyle = '';
                    if ($trendBg) $trendStyle .= 'background:' . e($trendBg) . ';padding:14px 10px;border-radius:12px;margin-bottom:20px;';
                    if ($trendTxt) $trendStyle .= 'color:' . e($trendTxt) . ';';
                    ?>
                    <div class="ms-trending-section-wrap" style="<?= $trendStyle ?>">
                        <div class="ms-sec-title" style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;<?= $trendTxt ? 'color:' . e($trendTxt) . ';' : '' ?>">
                            <div style="display:flex;align-items:center;gap:8px;">
                                <span><?= e($brand['trending_section_name'] ?: 'Top Trending Items') ?></span>
                                <span style="background:#fee2e2;color:#dc2626;font-size:10px;font-weight:800;padding:2px 7px;border-radius:10px;text-transform:uppercase;letter-spacing:0.5px;">🔥 Hot</span>
                            </div>
                        </div>
                        <div class="ms-item-grid">
                            <?php foreach ($trendingProducts as $p):
                                $pMedia = storefront_get_product_media($p, $bid);
                                $pUrl = public_store_product_url($storeBiz, $p);
                                $pInfo = storefront_parse_product_display_info($p, $bid);
                                $inStock = !empty($pInfo['in_stock']);
                                $attrText = $pInfo['attr_text'];
                                $varCount = $pInfo['variant_count'];
                                $cardVariantJson = $varCount > 0 ? htmlspecialchars(json_encode($pInfo['variant_ui'] ?? storefront_variant_ui_rows($pInfo['variants'])), ENT_QUOTES, 'UTF-8') : '';
                                $sellingPrice = $pInfo['selling_price'];
                                $mrp = $pInfo['mrp'];
                                $discountPct = $pInfo['discount_percent'];
                                ?>
                                <div class="ms-product-card">
                                    <div class="ms-product-img-wrap">
                                        <a class="ms-product-img-link" href="<?= e($pUrl) ?>" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;text-decoration:none;position:relative;">
                                            <?php if ($discountPct > 0): ?>
                                                <span class="ms-card-discount-badge"><?= $discountPct ?>%<br>Off</span>
                                            <?php endif; ?>

                                            <?php if ($pMedia): ?>
                                                <div class="ms-card-img-track" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;">
                                                    <?php foreach ($pMedia as $idx => $m): ?>
                                                        <?php if (!empty($m['is_video'])): ?>
                                                            <div class="ms-card-media-slide <?= $idx === 0 ? 'is-active' : '' ?>" data-idx="<?= $idx ?>" style="<?= $idx === 0 ? 'display:flex;' : 'display:none;' ?>width:100%;height:100%;align-items:center;justify-content:center;background:#000;position:relative;border-radius:8px;overflow:hidden;">
                                                                <video src="<?= e($m['url']) ?>" controls playsinline preload="metadata" style="width:100%;height:100%;object-fit:cover;" onclick="event.stopPropagation();"></video>
                                                                <span style="position:absolute;top:8px;right:8px;background:rgba(0,0,0,0.7);color:#fff;padding:3px 8px;border-radius:12px;font-size:10px;font-weight:700;display:flex;align-items:center;gap:4px;pointer-events:none;z-index:2;">
                                                                    <svg width="10" height="10" viewBox="0 0 24 24" fill="#c084fc"><path d="M8 5v14l11-7z"/></svg> Video
                                                                </span>
                                                            </div>
                                                        <?php else: ?>
                                                            <img src="<?= e($m['url']) ?>" alt="<?= e((string) $p['name']) ?>" class="ms-card-media-slide <?= $idx === 0 ? 'is-active' : '' ?>" data-idx="<?= $idx ?>" style="<?= $idx === 0 ? '' : 'display:none;' ?>">
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                    <rect x="3" y="3" width="18" height="18" rx="3" ry="3"/>
                                                    <circle cx="8.5" cy="8.5" r="1.5" fill="#cbd5e1"/>
                                                    <polyline points="21 15 16 10 5 21" fill="none" stroke="#cbd5e1"/>
                                                </svg>
                                            <?php endif; ?>
                                        </a>

                                        <?php if (count($pMedia) > 1): ?>
                                            <button type="button" class="ms-card-arrow ms-card-arrow-prev" onclick="event.preventDefault(); event.stopPropagation(); sfCardSlide(this, -1);" aria-label="Previous">‹</button>
                                            <button type="button" class="ms-card-arrow ms-card-arrow-next" onclick="event.preventDefault(); event.stopPropagation(); sfCardSlide(this, 1);" aria-label="Next">›</button>
                                            <div class="ms-card-dots">
                                                <?php foreach ($pMedia as $dIdx => $d): ?>
                                                    <span class="ms-card-dot<?= $dIdx === 0 ? ' is-active' : '' ?>"></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ms-product-body">
                                        <div>
                                            <a class="ms-product-name" href="<?= e($pUrl) ?>"><?= e((string) $p['name']) ?></a>
                                            <?php 
                                            $pDesc = trim((string)($p['sales_description'] ?? $p['description'] ?? ''));
                                            $displayAttr = $attrText !== '' ? $attrText : $pDesc;
                                            if ($displayAttr !== ''): ?>
                                                <div class="ms-product-attr"><?= e($displayAttr) ?></div>
                                            <?php endif; ?>
                                            <?php if ($varCount > 0): ?>
                                                <a href="<?= e($pUrl) ?>" class="ms-product-variants-link">+<?= max(1, $varCount - 1) ?> variants</a>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div class="ms-product-price-row">
                                                <?php if (empty($brand['hide_product_price'])): ?>
                                                    <span class="ms-product-price"><?= sf_money($currency, (float) $sellingPrice) ?></span>
                                                    <?php if ($mrp > $sellingPrice && $mrp > 0): ?>
                                                        <span class="ms-product-mrp"><?= sf_money($currency, (float) $mrp) ?></span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($pInfo['has_offer'])): ?>
                                                <div style="margin-top:2px; margin-bottom:4px;">
                                                    <span style="font-size:10px; font-weight:700; color:#4338ca; background:#e0e7ff; padding:1px 6px; border-radius:4px;">🏷️ <?= e($pInfo['offer_name']) ?></span>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (!$inStock): ?>
                                                <button type="button" class="ms-card-add-btn is-disabled" disabled>Out of Stock</button>
                                            <?php else: ?>
                                                <form method="post" class="ms-card-add-form sf-store-cart-form" style="margin:0;" <?= $varCount > 0 ? 'data-variants="' . $cardVariantJson . '"' : '' ?> onsubmit="handleAjaxAddToCart(event, this);">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="add_to_cart">
                                                    <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                                                    <input type="hidden" name="variant_id" value="">
                                                    <input type="hidden" name="qty" value="1">
                                                    <input type="hidden" name="redirect_page" value="home">
                                                    <button type="submit" class="ms-card-add-btn">
                                                        <span>Add to cart</span>
                                                    </button>
                                                    <button type="button" class="ms-card-buy-btn" onclick="handleBuyNow(event, this.form);">
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                                                        <span>Buy Now</span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                <?php elseif ($homeSec === 'item' && ($brand['show_items'] || $submenuId)): ?>
                    <div class="ms-sec-title" style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                        <span><?= $submenuId ? e($activeSubmenuName ?: 'Submenu items') : ($catId ? 'Category items' : e($brand['item_section_name'] ?: 'All Items')) ?></span>
                        <?php if ($submenuId || $catId): ?>
                            <a href="<?= e($homeUrl) ?>" style="font-size:12.5px;font-weight:600;color:var(--accent, #2563eb);text-decoration:none;">View All</a>
                        <?php endif; ?>
                    </div>
                    <?php if (!$products): ?>
                        <div class="ms-empty">No items to show.</div>
                    <?php else: ?>
                        <div class="ms-item-grid">
                            <?php foreach ($products as $p):
                                $pMedia = storefront_get_product_media($p, $bid);
                                $pUrl = public_store_product_url($storeBiz, $p);
                                $pInfo = storefront_parse_product_display_info($p, $bid);
                                $inStock = !empty($pInfo['in_stock']);
                                $attrText = $pInfo['attr_text'];
                                $varCount = $pInfo['variant_count'];
                                $cardVariantJson = $varCount > 0 ? htmlspecialchars(json_encode($pInfo['variant_ui'] ?? storefront_variant_ui_rows($pInfo['variants'])), ENT_QUOTES, 'UTF-8') : '';
                                $sellingPrice = $pInfo['selling_price'];
                                $mrp = $pInfo['mrp'];
                                $discountPct = $pInfo['discount_percent'];
                                ?>
                                <div class="ms-product-card">
                                    <div class="ms-product-img-wrap">
                                        <a class="ms-product-img-link" href="<?= e($pUrl) ?>" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;text-decoration:none;position:relative;">
                                            <?php if ($discountPct > 0): ?>
                                                <span class="ms-card-discount-badge"><?= $discountPct ?>%<br>Off</span>
                                            <?php endif; ?>

                                            <?php if ($pMedia): ?>
                                                <div class="ms-card-img-track" style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;">
                                                    <?php foreach ($pMedia as $idx => $m): ?>
                                                        <?php if (!empty($m['is_video'])): ?>
                                                            <div class="ms-card-media-slide <?= $idx === 0 ? 'is-active' : '' ?>" data-idx="<?= $idx ?>" style="<?= $idx === 0 ? 'display:flex;' : 'display:none;' ?>width:100%;height:100%;align-items:center;justify-content:center;background:#000;position:relative;border-radius:8px;overflow:hidden;">
                                                                <video src="<?= e($m['url']) ?>" controls playsinline preload="metadata" style="width:100%;height:100%;object-fit:cover;" onclick="event.stopPropagation();"></video>
                                                                <span style="position:absolute;top:8px;right:8px;background:rgba(0,0,0,0.7);color:#fff;padding:3px 8px;border-radius:12px;font-size:10px;font-weight:700;display:flex;align-items:center;gap:4px;pointer-events:none;z-index:2;">
                                                                    <svg width="10" height="10" viewBox="0 0 24 24" fill="#c084fc"><path d="M8 5v14l11-7z"/></svg> Video
                                                                </span>
                                                            </div>
                                                        <?php else: ?>
                                                            <img src="<?= e($m['url']) ?>" alt="<?= e((string) $p['name']) ?>" class="ms-card-media-slide <?= $idx === 0 ? 'is-active' : '' ?>" data-idx="<?= $idx ?>" style="<?= $idx === 0 ? '' : 'display:none;' ?>">
                                                        <?php endif; ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                    <rect x="3" y="3" width="18" height="18" rx="3" ry="3"/>
                                                    <circle cx="8.5" cy="8.5" r="1.5" fill="#cbd5e1"/>
                                                    <polyline points="21 15 16 10 5 21" fill="none" stroke="#cbd5e1"/>
                                                </svg>
                                            <?php endif; ?>
                                        </a>

                                        <?php if (count($pMedia) > 1): ?>
                                            <button type="button" class="ms-card-arrow ms-card-arrow-prev" onclick="event.preventDefault(); event.stopPropagation(); sfCardSlide(this, -1);" aria-label="Previous">‹</button>
                                            <button type="button" class="ms-card-arrow ms-card-arrow-next" onclick="event.preventDefault(); event.stopPropagation(); sfCardSlide(this, 1);" aria-label="Next">›</button>
                                            <div class="ms-card-dots">
                                                <?php foreach ($pMedia as $dIdx => $d): ?>
                                                    <span class="ms-card-dot<?= $dIdx === 0 ? ' is-active' : '' ?>"></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ms-product-body">
                                        <div>
                                            <a class="ms-product-name" href="<?= e($pUrl) ?>"><?= e((string) $p['name']) ?></a>
                                            <?php 
                                            $pDesc = trim((string)($p['sales_description'] ?? $p['description'] ?? ''));
                                            $displayAttr = $attrText !== '' ? $attrText : $pDesc;
                                            if ($displayAttr !== ''): ?>
                                                <div class="ms-product-attr"><?= e($displayAttr) ?></div>
                                            <?php endif; ?>
                                            <?php if ($varCount > 0): ?>
                                                <a href="<?= e($pUrl) ?>" class="ms-product-variants-link">+<?= max(1, $varCount - 1) ?> variants</a>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div class="ms-product-price-row">
                                                <?php if (empty($brand['hide_product_price'])): ?>
                                                    <span class="ms-product-price"><?= sf_money($currency, (float) $sellingPrice) ?></span>
                                                    <?php if ($mrp > $sellingPrice && $mrp > 0): ?>
                                                        <span class="ms-product-mrp"><?= sf_money($currency, (float) $mrp) ?></span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($pInfo['has_offer'])): ?>
                                                <div style="margin-top:2px; margin-bottom:4px;">
                                                    <span style="font-size:10px; font-weight:700; color:#4338ca; background:#e0e7ff; padding:1px 6px; border-radius:4px;">🏷️ <?= e($pInfo['offer_name']) ?></span>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (!$inStock): ?>
                                                <button type="button" class="ms-card-add-btn is-disabled" disabled>Out of Stock</button>
                                            <?php else: ?>
                                                <form method="post" class="ms-card-add-form sf-store-cart-form" style="margin:0;" <?= $varCount > 0 ? 'data-variants="' . $cardVariantJson . '"' : '' ?> onsubmit="handleAjaxAddToCart(event, this);">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="add_to_cart">
                                                    <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                                                    <input type="hidden" name="variant_id" value="">
                                                    <input type="hidden" name="qty" value="1">
                                                    <input type="hidden" name="redirect_page" value="home">
                                                    <button type="submit" class="ms-card-add-btn">
                                                        <span>Add to cart</span>
                                                    </button>
                                                    <button type="button" class="ms-card-buy-btn" onclick="handleBuyNow(event, this.form);">
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                                                        <span>Buy Now</span>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!empty($brand['show_image_disclaimer'])): ?>
                            <div style="font-size:11.5px;color:#94a3b8;margin-top:14px;text-align:center;">* Product images are for representation purposes only.</div>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
                <?php endforeach; ?>

            <?php elseif ($page === 'product'):
                $rawId = trim((string) ($_GET['id'] ?? ''));
                $targetSku = trim((string) ($_GET['sku'] ?? ''));
                $targetId = is_numeric($rawId) ? (int) $rawId : 0;
                if ($targetSku === '' && !is_numeric($rawId) && $rawId !== '' && !str_starts_with($rawId, '{{')) {
                    $targetSku = $rawId;
                }
                $product = null;
                // 1. If SKU is given, search by SKU first
                if ($targetSku !== '' && function_exists('get_product_by_sku')) {
                    $product = get_product_by_sku($targetSku, $bid);
                }
                // 2. If not found and target ID is valid, search by ID
                if (!$product && $targetId > 0) {
                    $product = get_product_by_id($targetId, $bid);
                }
                // 3. Fallback: if rawId was numeric, it might also be a numeric SKU
                if (!$product && $rawId !== '' && function_exists('get_product_by_sku')) {
                    $product = get_product_by_sku($rawId, $bid);
                }
                if (!$product || ($product['status'] ?? '') !== 'active' || (isset($product['show_on_store']) && (int)$product['show_on_store'] === 0)): ?>
                    <div class="ms-empty">This product is not available.</div>
                <?php else:
                    $variants = function_exists('get_product_variants') ? get_product_variants((int) $product['id'], $bid) : [];
                    $selectedVariantId = !empty($_GET['variant_id']) ? (int) $_GET['variant_id'] : null;
                    if (!$selectedVariantId && $targetSku !== '' && !empty($variants)) {
                        foreach ($variants as $v) {
                            if (strcasecmp((string)($v['sku'] ?? ''), $targetSku) === 0) {
                                $selectedVariantId = (int)$v['id'];
                                break;
                            }
                        }
                    }
                    if (!$selectedVariantId && !empty($variants[0]['id'])) {
                        $selectedVariantId = (int)$variants[0]['id'];
                    }
                    
                    $activeVariant = null;
                    if ($variants) {
                        foreach ($variants as $v) {
                            if ((int)$v['id'] === $selectedVariantId) {
                                $activeVariant = $v;
                                break;
                            }
                        }
                        if (!$activeVariant) {
                            $activeVariant = $variants[0];
                            $selectedVariantId = (int)$variants[0]['id'];
                        }
                    }

                    $variantUi = storefront_variant_ui_rows($variants);
                    $currentPrice = $activeVariant ? (float)$activeVariant['selling_price'] : (float)$product['selling_price'];
                    if ($activeVariant && (float)$activeVariant['selling_price'] <= 0) {
                        $currentPrice = (float)$product['selling_price'];
                    }
                    $pdpOrigPrice = $currentPrice;
                    $pdpHasOffer = false;
                    $pdpOfferName = '';
                    $pdpDiscountPct = 0;
                    if (!function_exists('get_product_active_offer')) {
                        require_once __DIR__ . '/includes/promotions_db.php';
                    }
                    $pdpOffer = function_exists('get_product_active_offer') ? get_product_active_offer((int)$product['id'], $bid) : null;
                    if ($pdpOffer && (float)($pdpOffer['discount_percent'] ?? 0) > 0) {
                        $pdpHasOffer = true;
                        $pdpOfferName = (string)($pdpOffer['promo_name'] ?? '');
                        $pdpDiscountPct = (float)$pdpOffer['discount_percent'];
                        $currentPrice = max(0.00, round($pdpOrigPrice * (1.0 - ($pdpDiscountPct / 100.0)), 2));
                    }
                    $inStock = storefront_product_is_in_stock($product, $variants);
                    $stockQty = $activeVariant ? (int)$activeVariant['stock_quantity'] : (int)$product['stock_quantity'];
                    $pdpVariantJson = $variants ? htmlspecialchars(json_encode($variantUi), ENT_QUOTES, 'UTF-8') : '';
                    $pdpMedia = storefront_get_product_media($product, $bid);
                    $firstImgUrl = '';
                    if (!empty($product['image_path'])) {
                        $firstImgUrl = sf_product_image((string) $product['image_path']);
                    }
                    if ($firstImgUrl === '') {
                        foreach ($pdpMedia as $m) {
                            if (empty($m['is_video'])) {
                                $firstImgUrl = $m['url'];
                                break;
                            }
                        }
                    }
                    if ($firstImgUrl === '' && !empty($pdpMedia[0]['url'])) {
                        $firstImgUrl = $pdpMedia[0]['url'];
                    }
                    ?>
                    <div class="ms-pdp-wrap">
                        <a href="<?= e($homeUrl) ?>" class="ms-legal-back" style="display:inline-flex;margin-bottom:16px;">← Back to Store</a>

                        <!-- Top 2-Column Product Detail Card -->
                        <div class="ms-pdp-top-card">
                            <!-- Left: High-Res Image/Video Gallery -->
                            <div class="ms-pdp-gallery-card">
                                <div class="ms-pdp-main-wrap" style="position:relative;">
                                    <?php if ($pdpMedia): ?>
                                        <img src="<?= e($firstImgUrl) ?>" alt="<?= e((string) $product['name']) ?>" id="pdpMainImg" data-idx="0" style="<?= (!empty($pdpMedia[0]['is_video'])) ? 'display:none;' : '' ?>">
                                        <video id="pdpMainVideo" controls playsinline preload="metadata" style="<?= (!empty($pdpMedia[0]['is_video'])) ? 'display:block;' : 'display:none;' ?>width:100%;height:100%;max-height:460px;object-fit:contain;background:#000;border-radius:8px;"></video>
                                        <?php if (count($pdpMedia) > 1): ?>
                                            <button type="button" class="ms-pdp-arrow ms-pdp-arrow-prev" onclick="sfPdpSlide(-1)" aria-label="Previous media">‹</button>
                                            <button type="button" class="ms-pdp-arrow ms-pdp-arrow-next" onclick="sfPdpSlide(1)" aria-label="Next media">›</button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <svg width="84" height="84" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="3" y="3" width="18" height="18" rx="3" ry="3"/>
                                            <circle cx="8.5" cy="8.5" r="1.5" fill="#cbd5e1"/>
                                            <polyline points="21 15 16 10 5 21" fill="none" stroke="#cbd5e1"/>
                                        </svg>
                                    <?php endif; ?>
                                </div>
                                <?php if (count($pdpMedia) > 1): ?>
                                    <div class="ms-pdp-thumbs">
                                        <?php foreach ($pdpMedia as $tIdx => $m): ?>
                                            <div class="ms-pdp-thumb<?= $tIdx === 0 ? ' is-active' : '' ?>" onclick="sfPdpSetMedia(<?= $tIdx ?>)" style="position:relative;overflow:hidden;">
                                                <?php if (!empty($m['is_video'])): ?>
                                                    <div style="width:100%;height:100%;background:#1e1b4b;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#fff;border-radius:4px;">
                                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="#a855f7"><path d="M8 5v14l11-7z"/></svg>
                                                        <span style="font-size:9.5px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;color:#c084fc;">Video</span>
                                                    </div>
                                                <?php else: ?>
                                                    <img src="<?= e($m['url']) ?>" alt="Thumbnail <?= $tIdx + 1 ?>">
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Right: Product Information & Actions -->
                            <div class="ms-pdp-info">
                                <h1 class="ms-pdp-title"><?= e((string) $product['name']) ?></h1>

                                <?php if (empty($brand['hide_product_price'])): ?>
                                    <div class="ms-pdp-price" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                        <span><?= sf_money($currency, $currentPrice) ?></span>
                                        <?php if ($pdpHasOffer || ((float)($product['mrp'] ?? 0) > $currentPrice)): ?>
                                            <span style="font-size:16px; color:#94a3b8; text-decoration:line-through; font-weight:500;">
                                                <?= sf_money($currency, $pdpHasOffer ? $pdpOrigPrice : (float)$product['mrp']) ?>
                                            </span>
                                            <span style="background:#fee2e2; color:#ef4444; font-size:12px; font-weight:800; padding:2px 8px; border-radius:6px;">
                                                <?= round($pdpDiscountPct ?: (((float)($product['mrp'] ?? 0) - $currentPrice) / (float)$product['mrp'] * 100)) ?>% OFF
                                            </span>
                                            <?php if ($pdpHasOffer): ?>
                                                <span style="background:#e0e7ff; color:#4338ca; font-size:11px; font-weight:700; padding:2px 8px; border-radius:6px;">
                                                    🏷️ <?= e($pdpOfferName) ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($variants)): ?>
                                    <div class="ms-pdp-opt-title">Choose size and colour</div>
                                    <div class="sf-pdp-variant-pick" id="sfPdpVariantPick">
                                        <div class="sf-variant-row" id="sfPdpSizeRow" style="display:none;">
                                            <span class="sf-variant-label">Size</span>
                                            <div class="sf-variant-chips" id="sfPdpSizes"></div>
                                        </div>
                                        <div class="sf-variant-row" id="sfPdpColourRow" style="display:none;">
                                            <span class="sf-variant-label">Colour</span>
                                            <div class="sf-variant-chips" id="sfPdpColours"></div>
                                        </div>
                                        <div class="sf-variant-meta" id="sfPdpVariantMeta"></div>
                                    </div>
                                <?php endif; ?>

                                <form method="post" class="sf-store-cart-form" style="margin-top:auto;" <?= $variants ? 'data-variants="' . $pdpVariantJson . '"' : '' ?> onsubmit="handleAjaxAddToCart(event, this);">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="add_to_cart">
                                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                    <input type="hidden" name="variant_id" id="sfPdpVariantId" value="<?= $selectedVariantId ? (int) $selectedVariantId : '' ?>">
                                    <input type="hidden" name="redirect_page" value="product">
                                    <input type="hidden" name="return_sku" value="<?= !empty($product['sku']) ? e((string)$product['sku']) : '' ?>">
                                    <input type="hidden" name="return_id" value="<?= (int) $product['id'] ?>">

                                    <div class="ms-pdp-action-row" style="display:flex;flex-direction:column;gap:8px;">
                                        <div style="display:flex;align-items:center;gap:10px;width:100%;">
                                            <div class="ms-pdp-stepper">
                                                <button type="button" class="ms-pdp-step-btn" id="pdpMinus" aria-label="Decrease quantity">−</button>
                                                <input type="number" name="qty" id="pdpQty" class="ms-pdp-qty-val" value="1" min="1" max="<?= $inStock ? max(1, $stockQty) : 1 ?>" <?= $inStock ? '' : 'disabled' ?>>
                                                <button type="button" class="ms-pdp-step-btn" id="pdpPlus" aria-label="Increase quantity">+</button>
                                            </div>

                                            <button type="submit" class="ms-pdp-add-btn" style="flex:1;" <?= $inStock ? '' : 'disabled' ?>>
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                                                <span><?= $inStock ? 'Add to Cart' : 'Out of Stock' ?></span>
                                            </button>
                                        </div>
                                        <?php if ($inStock): ?>
                                            <button type="button" class="ms-pdp-buy-btn" onclick="handleBuyNow(event, this.form);">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                                                <span>Buy Now</span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Specifications Section -->
                        <div class="ms-pdp-sec-title">Specifications</div>
                        <div class="ms-pdp-specs-card">
                            <div class="ms-pdp-spec-row">
                                <div class="ms-pdp-spec-key">Unit</div>
                                <div class="ms-pdp-spec-val"><?= e((string)($product['unit'] ?: 'pcs')) ?></div>
                            </div>
                            <?php if (!empty($product['manufacturer']) || !empty($product['brand'])): ?>
                                <div class="ms-pdp-spec-row">
                                    <div class="ms-pdp-spec-key">Manufacturer</div>
                                    <div class="ms-pdp-spec-val"><?= e((string)($product['manufacturer'] ?: $product['brand'])) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($product['category_name'])): ?>
                                <div class="ms-pdp-spec-row">
                                    <div class="ms-pdp-spec-key">Category</div>
                                    <div class="ms-pdp-spec-val"><?= e((string)$product['category_name']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($product['sku'])): ?>
                                <div class="ms-pdp-spec-row">
                                    <div class="ms-pdp-spec-key">SKU / Item Code</div>
                                    <div class="ms-pdp-spec-val"><?= e((string)$product['sku']) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($product['description'])): ?>
                                <div class="ms-pdp-spec-row">
                                    <div class="ms-pdp-spec-key">Description</div>
                                    <div class="ms-pdp-spec-val" style="font-weight:400;line-height:1.6;"><?= nl2br(e((string)$product['description'])) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Highlights Section -->
                        <div class="ms-pdp-sec-title">Highlights</div>
                        <div class="ms-pdp-highlights-grid">
                            <div class="ms-pdp-hl-item">
                                <div class="ms-pdp-hl-icon">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/></svg>
                                </div>
                                <div class="ms-pdp-hl-label">Pay on Delivery</div>
                            </div>
                            <div class="ms-pdp-hl-item">
                                <div class="ms-pdp-hl-icon">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                                </div>
                                <div class="ms-pdp-hl-label">Fast Delivery</div>
                            </div>
                            <div class="ms-pdp-hl-item">
                                <div class="ms-pdp-hl-icon">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                </div>
                                <div class="ms-pdp-hl-label">100% Genuine</div>
                            </div>
                            <div class="ms-pdp-hl-item">
                                <div class="ms-pdp-hl-icon">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                                </div>
                                <div class="ms-pdp-hl-label">Easy Returns</div>
                            </div>
                        </div>
                    </div>

                    <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        var minusBtn = document.getElementById('pdpMinus');
                        var plusBtn = document.getElementById('pdpPlus');
                        var qtyInput = document.getElementById('pdpQty');
                        if (minusBtn && plusBtn && qtyInput) {
                            minusBtn.addEventListener('click', function() {
                                var val = parseInt(qtyInput.value, 10) || 1;
                                if (val > 1) {
                                    qtyInput.value = val - 1;
                                }
                            });
                            plusBtn.addEventListener('click', function() {
                                var val = parseInt(qtyInput.value, 10) || 1;
                                var max = parseInt(qtyInput.getAttribute('max'), 10) || 999;
                                if (val < max) {
                                    qtyInput.value = val + 1;
                                }
                            });
                        }
                        if (typeof sfInitStorePdpVariants === 'function') {
                            sfInitStorePdpVariants(<?= !empty($variantUi) ? json_encode($variantUi) : '[]' ?>, { price: <?= (float)$product['selling_price'] ?>, stock: <?= (int)$product['stock_quantity'] ?> });
                        }
                        <?php if (!empty($product['sku']) && empty($_GET['sku'])): ?>
                        if (window.history && window.history.replaceState) {
                            try {
                                var canonicalUrl = <?= json_encode(public_store_product_url($storeBiz, $product)) ?>;
                                window.history.replaceState(null, '', canonicalUrl);
                            } catch(e) {}
                        }
                        <?php endif; ?>
                    });
                    </script>
                <?php endif; ?>

            <?php elseif ($page === 'cart'):
                $hydrated = $drawerCart;
                ?>
                <div class="ms-form-card">
                    <h1 style="font-size:20px;font-weight:800;margin-bottom:16px">Shopping Cart</h1>
                    <?php if (empty($hydrated['lines'])): ?>
                        <div class="ms-empty">Your cart is empty.</div>
                        <a class="ms-btn" href="<?= e($homeUrl) ?>" style="margin-top:12px">Start Shopping</a>
                    <?php else: ?>
                        <?php foreach ($hydrated['lines'] as $line): $p = $line['product']; ?>
                            <div class="ms-cart-line">
                                <div>
                                    <strong style="text-transform:uppercase"><?= e((string) $p['name']) ?></strong>
                                    <form method="post" style="margin-top:6px;display:flex;gap:6px">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_cart">
                                        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                                        <input type="hidden" name="variant_id" value="<?= (int) ($line['variant_id'] ?? 0) ?>">
                                        <input class="ms-input" style="width:70px;margin:0" type="number" name="qty" min="0" value="<?= (int) $line['qty'] ?>">
                                        <button class="ms-btn-ghost" type="submit" style="padding:6px 10px;font-size:12px">Update</button>
                                    </form>
                                </div>
                                <div style="font-weight:700"><?= sf_money($currency, (float) $line['line_total']) ?></div>
                            </div>
                        <?php endforeach; ?>
                        <div class="ms-total"><span>Total</span><span><?= sf_money($currency, $hydrated['total']) ?></span></div>
                        <a class="ms-btn" href="<?= e($checkoutUrl) ?>">Proceed to Checkout</a>
                    <?php endif; ?>
                </div>

            <?php elseif ($page === 'checkout'):
                $hydrated = $drawerCart;
                if (empty($hydrated['lines'])): ?>
                    <div class="ms-form-card">
                        <div class="ms-empty">Your cart is empty.</div>
                        <a class="ms-btn" href="<?= e($homeUrl) ?>" style="margin-top:12px">Start Shopping</a>
                    </div>
                <?php else: 
                    $savedLoc = get_storefront_delivery_location($bid);
                    $locAddress = trim((string)($savedLoc['formatted'] ?? $storeShopper['address'] ?? ''));
                    $locName = storefront_clean_person_name((string)($savedLoc['name'] ?? $storeShopper['name'] ?? ''));
                    $locPhone = trim((string)($savedLoc['phone'] ?? $storeShopper['phone'] ?? ''));
                    $locEmail = trim((string)($storeShopper['email'] ?? ''));
                    $hasDeliveryLoc = ($locAddress !== '');
                    ?>
                    <?php if (!$hasDeliveryLoc): ?>
                        <div class="ms-form-card" style="text-align:center;padding:40px 24px;max-width:520px;">
                            <div class="ms-loc-art-wrap" style="margin:0 auto 16px;display:flex;justify-content:center;">
                                <svg viewBox="0 0 200 200" width="150" height="150" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="100" cy="100" r="75" fill="#f8fafc"/>
                                    <g transform="translate(70, 36)">
                                        <path d="M30 0 C13.4 0 0 13.4 0 30 C0 55 30 84 30 84 C30 84 60 55 60 30 C60 13.4 46.6 0 30 0 Z" fill="#818cf8" opacity="0.15"/>
                                        <path d="M30 4 C15.6 4 4 15.6 4 30 C4 52 30 78 30 78 C30 78 56 52 56 30 C56 15.6 44.4 4 30 4 Z" fill="var(--ms-header, #083d30)"/>
                                        <circle cx="30" cy="28" r="14" fill="#ffffff"/>
                                        <circle cx="48" cy="12" r="10" fill="var(--ms-header, #083d30)"/>
                                        <path d="M48 7v10M43 12h10" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round"/>
                                    </g>
                                    <ellipse cx="100" cy="155" rx="30" ry="6" fill="#cbd5e1" opacity="0.6"/>
                                </svg>
                            </div>
                            <h1 style="font-size:22px;font-weight:800;color:#0f172a;margin:0 0 6px;">Add Delivery Location</h1>
                            <p style="font-size:14px;color:#64748b;margin:0 0 24px;">Let us know where we should send your orders</p>
                            <button type="button" class="ms-btn" style="max-width:280px;margin:0 auto;" onclick="openLocationDrawerFromCheckout()">Add Address</button>
                        </div>
                    <?php else: ?>
                        <div class="ms-form-card" style="max-width:580px;">
                            <h1 style="font-size:20px;font-weight:800;margin-bottom:18px;color:#0f172a;">Review & Place Order</h1>
                            <form method="post" id="msCheckoutForm" onsubmit="return handleCheckoutSubmit(event, this)">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="place_order">
                                <input type="hidden" name="name" value="<?= e($locName) ?>">
                                <input type="hidden" name="phone" value="<?= e($locPhone) ?>">
                                <input type="hidden" name="email" value="<?= e($locEmail) ?>">
                                <input type="hidden" name="address" value="<?= e($locAddress) ?>">

                                <!-- Delivery Address Card -->
                                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin-bottom:20px;">
                                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                                        <div style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:13.5px;color:#0f172a;">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-5.4 7-11a7 7 0 10-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                            <span>Delivering to</span>
                                        </div>
                                        <button type="button" onclick="openLocationDrawerFromCheckout()" style="background:none;border:none;color:#2563eb;font-size:12.5px;font-weight:700;cursor:pointer;text-decoration:underline;padding:0;">Change Location</button>
                                    </div>
                                    <div style="font-size:14px;font-weight:700;color:#0f172a;margin-bottom:4px;"><?= e($locName) ?> <?= $locPhone ? ('· ' . e($locPhone)) : '' ?></div>
                                    <div style="font-size:13.5px;color:#475569;line-height:1.45;"><?= e($locAddress) ?></div>
                                </div>

                                <!-- Items in Order -->
                                <div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:20px;">
                                    <div style="font-size:13.5px;font-weight:700;color:#0f172a;margin-bottom:10px;display:flex;align-items:center;justify-content:space-between;">
                                        <span>Order Items (<?= count($hydrated['lines'] ?? []) ?>)</span>
                                        <span style="font-size:12px;color:#64748b;font-weight:600;"><?= (int)($hydrated['qty'] ?? 0) ?> Qty</span>
                                    </div>
                                    <?php foreach (($hydrated['lines'] ?? []) as $line):
                                        $p = $line['product'];
                                        $img = sf_product_image($p['image_path'] ?? null);
                                        $uPrice = (float)$line['unit_price'];
                                        $lQty = (int)$line['qty'];
                                        $lTotal = $uPrice * $lQty;
                                    ?>
                                        <div style="display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid #f1f5f9;">
                                            <div style="width:48px;height:48px;border-radius:6px;background:#f8fafc;border:1px solid #e2e8f0;display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0;">
                                                <?php if ($img): ?>
                                                    <img src="<?= e($img) ?>" alt="" style="width:100%;height:100%;object-fit:cover;">
                                                <?php else: ?>
                                                    <span style="font-size:20px;">📦</span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="flex:1;min-width:0;">
                                                <div style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e((string)$p['name']) ?></div>
                                                <div style="font-size:12px;color:#64748b;"><?= sf_money($currency, $uPrice) ?> × <?= $lQty ?></div>
                                            </div>
                                            <div style="font-size:13.5px;font-weight:800;color:#0f172a;white-space:nowrap;"><?= sf_money($currency, $lTotal) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Payment Method -->
                                <label class="ms-label">Payment Method</label>
                                <select class="ms-select" name="payment_method" id="msCheckoutSelectedPaymentMethod" style="margin-bottom:18px;">
                                    <?php foreach ($storePaymentMethods as $pmKey => $pmInfo): ?>
                                        <option value="<?= e($pmKey) ?>"><?= e($pmInfo['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="hidden" name="razorpay_order_id" id="msCheckoutRzpOrderId" value="">
                                <input type="hidden" name="razorpay_payment_id" id="msCheckoutRzpPaymentId" value="">
                                <input type="hidden" name="razorpay_signature" id="msCheckoutRzpSignature" value="">
                                <?php if (!empty($brand['payment_instructions'])): ?>
                                    <div style="font-size:12.5px;color:#64748b;margin-top:-10px;margin-bottom:16px;background:#f8fafc;padding:8px 12px;border-radius:6px;border:1px solid #e2e8f0;">
                                        ℹ️ <?= e($brand['payment_instructions']) ?>
                                    </div>
                                <?php endif; ?>

                                <div class="ms-total"><span>Total</span><span><?= sf_money($currency, $hydrated['total']) ?></span></div>
                                <input type="hidden" name="checkout_as_guest" id="msPageCheckoutAsGuest" value="0">
                                <button class="ms-btn" type="submit" style="margin-top:14px;">Place Order</button>
                            </form>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

            <?php elseif ($page === 'profile' && $storeShopper): ?>
                <div class="ms-form-card">
                    <h1 style="font-size:20px;font-weight:800;margin-bottom:16px">Edit profile</h1>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_profile">
                        <label class="ms-label">Full name</label>
                        <input class="ms-input" type="text" name="name" required value="<?= e(storefront_clean_person_name((string) ($storeShopper['name'] ?? ''))) ?>">
                        <label class="ms-label">Email</label>
                        <input class="ms-input" type="email" name="email" required value="<?= e((string) ($storeShopper['email'] ?? '')) ?>">
                        <label class="ms-label">Phone</label>
                        <input class="ms-input" type="tel" name="phone" value="<?= e((string) ($storeShopper['phone'] ?? '')) ?>">
                        <input type="hidden" name="address" value="<?= e((string) ($storeShopper['address'] ?? '')) ?>">
                        <button class="ms-btn" type="submit">Save</button>
                    </form>
                </div>

            <?php elseif ($page === 'orders' && $storeShopper):
                $myOrders = get_storefront_customer_orders($bid, (int) $storeShopper['id']);
                ?>
                <div class="ms-form-card" style="max-width:600px;">
                    <h1 style="font-size:20px;font-weight:800;margin-bottom:16px">My Orders</h1>
                    <?php if (!$myOrders): ?>
                        <div class="ms-empty" style="padding:24px 0">You have no orders yet.</div>
                    <?php else: ?>
                        <?php foreach ($myOrders as $ord): 
                            $ordNum = (string) ($ord['order_number'] ?? ('#' . $ord['id']));
                            $ordDate = !empty($ord['created_at']) ? date('M j, Y · g:i A', strtotime($ord['created_at'])) : '';
                            $ordStatus = ucfirst((string) ($ord['order_status'] ?? 'pending'));
                            $ordUrl = public_store_url($storeBiz, 'order', ['id' => $ord['order_number'] ?: $ord['id']]);
                        ?>
                            <a href="<?= e($ordUrl) ?>" class="ms-cart-line" style="text-decoration:none;color:inherit;cursor:pointer;transition:background 0.15s;padding:12px 10px;border-radius:10px;">
                                <div>
                                    <strong style="color:#0f172a;font-size:14.5px;"><?= e($ordNum) ?></strong>
                                    <div class="ms-item-meta" style="margin-top:2px;"><?= e($ordDate) ?> · <span style="font-weight:600;color:var(--ms-header,#083d30);"><?= e($ordStatus) ?></span></div>
                                </div>
                                <div style="display:flex;align-items:center;gap:6px;">
                                    <span style="font-weight:800;color:#0f172a;font-size:15px;"><?= sf_money($currency, (float) ($ord['total_amount'] ?? 0)) ?></span>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            <?php elseif ($page === 'invoices' && $storeShopper):
                $myInvoices = get_storefront_customer_invoices($bid, (int) $storeShopper['id']);
                ?>
                <div class="ms-form-card">
                    <h1 style="font-size:20px;font-weight:800;margin-bottom:16px">Invoices</h1>
                    <?php if (!$myInvoices): ?>
                        <div class="ms-empty" style="padding:24px 0">No invoices yet.</div>
                    <?php else: ?>
                        <?php foreach ($myInvoices as $inv): ?>
                            <div class="ms-cart-line" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 0;border-bottom:1px solid #f1f5f9;">
                                <div>
                                    <strong style="color:#0f172a;font-size:14px;"><?= e((string) ($inv['invoice_number'] ?? ('#' . $inv['id']))) ?></strong>
                                    <div class="ms-item-meta"><?= e((string) ($inv['invoice_date'] ?? $inv['created_at'] ?? '')) ?></div>
                                </div>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div style="font-weight:700"><?= sf_money($currency, (float) ($inv['total_amount'] ?? 0)) ?></div>
                                    <a href="<?= APP_URL . '/invoice-view.php?id=' . (int)$inv['id'] . '&standalone=1' ?>" target="_blank" style="padding:6px 12px;border-radius:6px;background:#0f172a;color:#ffffff;font-size:12px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                                        <svg width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <span>Invoice</span>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            <?php elseif ($page === 'addresses' && $storeShopper):
                $savedLoc = get_storefront_delivery_location($bid);
                $prefillName = $savedLoc['name'] ?? storefront_clean_person_name((string)($storeShopper['name'] ?? ''));
                $prefillPhone = $savedLoc['phone'] ?? (string)($storeShopper['phone'] ?? '');
                $prefillDoor = $savedLoc['door_no'] ?? '';
                $prefillStreet = $savedLoc['street_area'] ?? '';
                $prefillCity = $savedLoc['city'] ?? '';
                $prefillState = $savedLoc['state'] ?? 'West Bengal';
                $prefillPincode = $savedLoc['pincode'] ?? '';
                $indianStates = [
                    'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh',
                    'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana',
                    'Himachal Pradesh', 'Jammon and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep',
                    'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry',
                    'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'
                ];
                ?>
                <div class="ms-form-card" style="max-width:560px;">
                    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid #f1f5f9;">
                        <div style="width:42px;height:42px;border-radius:50%;background:#eff6ff;color:#2563eb;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5.4 7-11a7 7 0 10-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        </div>
                        <div>
                            <h1 style="font-size:20px;font-weight:800;color:#0f172a;margin:0 0 2px;">Set Delivery Location</h1>
                            <p style="font-size:13px;color:#64748b;margin:0;">Manage your primary delivery address for orders</p>
                        </div>
                    </div>

                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_delivery_location">
                        <input type="hidden" name="return_page" value="addresses">

                        <div class="ms-loc-form-group">
                            <label class="ms-loc-label">Full Name<span class="ms-req">*</span></label>
                            <input type="text" name="name" class="ms-loc-input" required value="<?= e($prefillName) ?>" placeholder="e.g. John Doe">
                        </div>

                        <div class="ms-loc-form-group">
                            <label class="ms-loc-label">Phone Number<span class="ms-req">*</span></label>
                            <input type="tel" name="phone" class="ms-loc-input" required value="<?= e($prefillPhone) ?>" placeholder="e.g. 9876543210">
                        </div>

                        <div class="ms-loc-form-group">
                            <label class="ms-loc-label">Door No / Floor / Apartment<span class="ms-req">*</span></label>
                            <input type="text" name="door_no" class="ms-loc-input" required value="<?= e($prefillDoor) ?>" placeholder="e.g. Flat 4B, Sunshine Towers">
                        </div>

                        <div class="ms-loc-form-group">
                            <label class="ms-loc-label">Street / Area / Landmark<span class="ms-req">*</span></label>
                            <input type="text" name="street_area" class="ms-loc-input" required value="<?= e($prefillStreet) ?>" placeholder="e.g. Near City Center Mall">
                        </div>

                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div class="ms-loc-form-group">
                                <label class="ms-loc-label">City<span class="ms-req">*</span></label>
                                <input type="text" name="city" class="ms-loc-input" required value="<?= e($prefillCity) ?>" placeholder="e.g. Kolkata">
                            </div>
                            <div class="ms-loc-form-group">
                                <label class="ms-loc-label">Pincode<span class="ms-req">*</span></label>
                                <input type="text" name="pincode" class="ms-loc-input" required value="<?= e($prefillPincode) ?>" placeholder="e.g. 700001">
                            </div>
                        </div>

                        <div class="ms-loc-form-group">
                            <label class="ms-loc-label">State<span class="ms-req">*</span></label>
                            <select name="state" class="ms-loc-select" required>
                                <?php foreach ($indianStates as $st): ?>
                                    <option value="<?= e($st) ?>" <?= ($prefillState === $st) ? 'selected' : '' ?>><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button class="ms-btn" type="submit" style="margin-top:16px;">Save Delivery Location</button>
                    </form>
                </div>

            <?php elseif ($page === 'order' || $page === 'thanks'):
                $ordParam = trim((string)($_GET['id'] ?? $_GET['order'] ?? ''));
                $order = $ordParam !== '' ? get_storefront_order_details($bid, $ordParam) : null;
                $isNewOrder = !empty($_GET['new']);
                ?>
                <?php if (!$order): ?>
                    <div class="ms-order-view-wrap">
                        <div class="ms-order-card" style="text-align:center;padding:40px 20px;">
                            <div style="font-size:38px;margin-bottom:12px;">📦</div>
                            <h1 style="font-size:20px;font-weight:800;color:#0f172a;margin:0 0 6px;">Order Details</h1>
                            <p style="font-size:14px;color:#64748b;margin:0 0 20px;">We could not find the requested order details.</p>
                            <a class="ms-btn" href="<?= e(public_store_url($storeBiz, $storeShopper ? 'orders' : 'home')) ?>" style="display:inline-flex;width:auto;">
                                <?= $storeShopper ? 'View My Orders' : 'Continue Shopping' ?>
                            </a>
                        </div>
                    </div>
                <?php else:
                    $orderId = (int)$order['id'];
                    $orderNum = (string)($order['order_number'] ?? ('#' . $orderId));
                    $ordTotal = (float)($order['total_amount'] ?? 0);
                    $ordStatus = strtolower((string)($order['order_status'] ?? 'pending'));
                    $canCancel = in_array($ordStatus, ['pending', 'new', 'placed', 'processing', 'hold'], true);
                    $ordType = (($order['payment_method'] ?? '') === 'pickup') ? 'Store Pickup' : 'Home Delivery';
                    $custName = trim((string)($order['customer_name'] ?? (is_array($storeShopper) ? ($storeShopper['name'] ?? '') : '') ?: 'Guest Customer'));
                    $loginPhone = is_array($storeShopper) ? trim((string) ($storeShopper['phone'] ?? '')) : '';
                    $custPhone = $loginPhone !== '' ? $loginPhone : trim((string)($order['customer_phone'] ?? ''));
                    $custAddress = trim((string)($order['customer_address'] ?? (is_array($storeShopper) ? ($storeShopper['address'] ?? '') : '')));
                    ?>
                    <div class="ms-order-view-wrap">
                        <?php if ($isNewOrder): ?>
                            <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;padding:14px 18px;margin-bottom:16px;display:flex;align-items:center;gap:12px;">
                                <div style="width:32px;height:32px;border-radius:50%;background:#16a34a;color:#ffffff;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                                </div>
                                <div>
                                    <div style="font-weight:800;color:#166534;font-size:15px;">Order Placed Successfully! 🎉</div>
                                    <div style="font-size:13px;color:#15803d;">
                                        Thank you for shopping with us.
                                        <?php if (!empty($_GET['invoice']) || !empty($order['invoice_number'])): ?>
                                            Invoice <strong><?= e((string) ($_GET['invoice'] ?? $order['invoice_number'])) ?></strong> has been generated.
                                        <?php endif; ?>
                                        <span id="msWaInvoiceStatus"><?= $custPhone !== '' ? ' Sending invoice PDF to WhatsApp…' : '' ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="ms-order-view-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                            <a href="<?= e(public_store_url($storeBiz, $storeShopper ? 'orders' : 'home')) ?>" class="ms-order-view-back">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                                <span>Order Details</span>
                            </a>
                            <a href="<?= APP_URL . '/invoice-view.php?order_id=' . $orderId . '&standalone=1' ?>" target="_blank" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:#0f172a;color:#ffffff;border-radius:8px;font-size:13px;font-weight:700;text-decoration:none;box-shadow:0 1px 3px rgba(0,0,0,0.1);">
                                <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span>View / Print Invoice</span>
                            </a>
                        </div>

                        <!-- Card 1: Order Meta & Status -->
                        <div class="ms-order-card">
                            <div class="ms-order-top-row">
                                <div class="ms-order-id">Order ID <?= e($orderNum) ?></div>
                                <div class="ms-order-total-price"><?= sf_money($currency, $ordTotal) ?></div>
                            </div>
                            <div class="ms-order-type">Order Type: <?= e($ordType) ?></div>
                            <div class="ms-order-status-pill status-<?= e($ordStatus) ?>">
                                <span>📦</span>
                                <span>Order Status: <?= e($order['order_status_label']) ?></span>
                            </div>
                            <div class="ms-order-date">Ordered on <?= e($order['formatted_date']) ?></div>
                        </div>

                        <!-- Card 2: Payment Status -->
                        <div class="ms-order-card">
                            <div class="ms-order-sec-title">Payment Status</div>
                            <div class="ms-order-payment-row">
                                <div class="ms-order-payment-method">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                                    <span><?= e($order['payment_method_label']) ?></span>
                                </div>
                                <span class="ms-order-payment-badge <?= e($order['payment_status_badge']) ?>"><?= e($order['payment_status_label']) ?></span>
                            </div>
                        </div>

                        <!-- Card 3: Shipping Address -->
                        <div class="ms-order-card">
                            <div class="ms-order-sec-title">Shipping Address</div>
                            <div class="ms-order-addr-name"><?= e($custName) ?></div>
                            <?php if ($custAddress !== ''): ?>
                                <div class="ms-order-addr-text"><?= nl2br(e($custAddress)) ?></div>
                            <?php endif; ?>
                            <?php if ($custPhone !== ''): ?>
                                <div class="ms-order-addr-phone">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                    <span><?= e($custPhone) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Card 4: Items & Cost Summary -->
                        <div class="ms-order-card">
                            <div class="ms-order-sec-title">Items</div>
                            <table class="ms-order-items-table">
                                <thead>
                                    <tr>
                                        <th>Particulars</th>
                                        <th style="text-align:right;">Rate</th>
                                        <th style="text-align:center;">Qty</th>
                                        <th style="text-align:right;">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $calcSubtotal = 0;
                                    $calcTax = (float)($order['tax_amount'] ?? 0);
                                    foreach ($order['items'] as $item): 
                                        $iPrice = (float)($item['unit_price'] ?? 0);
                                        $iQty = (int)($item['quantity'] ?? 1);
                                        $iTotal = (float)($item['line_total'] ?? ($iPrice * $iQty));
                                        $calcSubtotal += $iTotal;
                                        $iImg = sf_product_image($item['image_path'] ?? null);
                                    ?>
                                        <tr>
                                            <td>
                                                <div class="ms-order-item-prod">
                                                    <?php if ($iImg): ?>
                                                        <img src="<?= e($iImg) ?>" alt="" class="ms-order-item-img">
                                                    <?php else: ?>
                                                        <div class="ms-order-item-img" style="display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:16px;">📦</div>
                                                    <?php endif; ?>
                                                    <div>
                                                        <div class="ms-order-item-name"><?= e((string)$item['product_name']) ?></div>
                                                        <?php if (!empty($item['product_sku'])): ?>
                                                            <div class="ms-order-item-sku"><?= e((string)$item['product_sku']) ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td style="text-align:right;white-space:nowrap;font-weight:600;"><?= sf_money($currency, $iPrice) ?></td>
                                            <td style="text-align:center;font-weight:600;"><?= $iQty ?></td>
                                            <td style="text-align:right;white-space:nowrap;font-weight:700;"><?= sf_money($currency, $iTotal) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            <div class="ms-order-summary-box">
                                <div class="ms-order-summary-row">
                                    <span>Sub Total (Tax Excluded)</span>
                                    <span><?= sf_money($currency, max(0, $calcSubtotal - $calcTax)) ?></span>
                                </div>
                                <div class="ms-order-summary-row">
                                    <span>Delivery Charge</span>
                                    <?php $ordDelivery = (float)($order['shipping_fee'] ?? 0); ?>
                                    <span style="<?= $ordDelivery > 0 ? 'color:#0284c7;font-weight:700;' : 'color:#16a34a;font-weight:600;' ?>"><?= $ordDelivery > 0 ? '+ ' . sf_money($currency, $ordDelivery) : 'Free' ?></span>
                                </div>
                                <?php if ($calcTax > 0): ?>
                                    <div class="ms-order-summary-row">
                                        <span>Tax</span>
                                        <span><?= sf_money($currency, $calcTax) ?></span>
                                    </div>
                                <?php endif; ?>
                                <div class="ms-order-summary-row is-total">
                                    <span>To be Paid</span>
                                    <span><?= sf_money($currency, $ordTotal) ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Actions: Cancel Order & Reorder -->
                        <div class="ms-order-actions-bar">
                            <?php if ($canCancel): ?>
                                <button type="button" class="ms-order-btn-cancel" onclick="openCancelOrderModal(<?= $orderId ?>, '<?= e(addslashes($orderNum)) ?>')">
                                    Cancel Order
                                </button>
                            <?php endif; ?>

                            <form method="post" style="flex:1;display:flex;margin:0;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reorder">
                                <input type="hidden" name="order_id" value="<?= $orderId ?>">
                                <button type="submit" class="ms-order-btn-reorder">
                                    Reorder
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

            <?php elseif ($page === 'privacy'):
                $customPolicy = trim((string)($brand['privacy_policy'] ?? ''));
                ?>
                <div class="ms-legal-card">
                    <a href="<?= e($homeUrl) ?>" class="ms-legal-back">← Back to Store</a>
                    <h1 class="ms-legal-title">Privacy Policy</h1>
                    <div class="ms-legal-meta">Last updated for <?= e($pageTitle) ?></div>

                    <div class="ms-legal-content">
                        <?php if ($customPolicy !== ''): ?>
                            <?= nl2br(e($customPolicy)) ?>
                        <?php else: ?>
                            <p>Welcome to <strong><?= e($pageTitle) ?></strong>. We value your privacy and are committed to protecting your personal information. This Privacy Policy explains how we collect, use, and safeguard your details when you visit our store or make a purchase.</p>
                            
                            <h3>1. Information We Collect</h3>
                            <p>When you create an account, place an order, or browse our store, we may collect the following information:</p>
                            <ul>
                                <li>Contact details such as your name, email address, and phone number.</li>
                                <li>Delivery and shipping address to fulfill your orders.</li>
                                <li>Order history, transaction details, and cart preferences.</li>
                            </ul>

                            <h3>2. How We Use Your Information</h3>
                            <p>We use the information we collect for the following purposes:</p>
                            <ul>
                                <li>To process, confirm, and deliver your orders accurately.</li>
                                <li>To provide order status updates and customer support.</li>
                                <li>To improve our products, services, and online shopping experience.</li>
                            </ul>

                            <h3>3. Data Security</h3>
                            <p>We implement strict technical and security measures to protect your personal information against unauthorized access, loss, or misuse.</p>

                            <h3>4. Contact Us</h3>
                            <p>If you have any questions or concerns regarding our Privacy Policy or your personal information, please reach out through our <a href="<?= e(public_store_url($storeBiz, 'contact')) ?>" style="color:var(--ms-accent,#2563eb);text-decoration:underline;">Contact Us</a> page.</p>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'about'):
                $aboutContent = trim((string)($brand['about_us_content'] ?? ''));
                ?>
                <div class="ms-legal-card">
                    <a href="<?= e($homeUrl) ?>" class="ms-legal-back">← Back to Store</a>
                    <h1 class="ms-legal-title">About Us</h1>
                    <div class="ms-legal-meta">Welcome to <?= e($pageTitle) ?></div>

                    <div class="ms-legal-content">
                        <?php if ($aboutContent !== ''): ?>
                            <?= nl2br(e($aboutContent)) ?>
                        <?php else: ?>
                            <p>Welcome to <strong><?= e($pageTitle) ?></strong>, your destination for premium quality products delivered right to your doorstep.</p>
                            
                            <h3>Our Mission</h3>
                            <p>We are dedicated to providing you with the best shopping experience, focusing on product authenticity, rapid fulfillment, and world-class customer service.</p>

                            <h3>Why Shop With Us?</h3>
                            <ul>
                                <li><strong>Handpicked Quality:</strong> We source and curate only the finest items for our customers.</li>
                                <li><strong>Express Delivery:</strong> Quick turnaround times and dependable delivery across all supported locations.</li>
                                <li><strong>Customer First:</strong> Dedicated assistance whenever you have questions or require support.</li>
                            </ul>

                            <p>Have a question or looking for assistance? Feel free to reach out anytime via our <a href="<?= e(public_store_url($storeBiz, 'contact')) ?>" style="color:var(--ms-accent,#2563eb);text-decoration:underline;">Contact Us</a> page.</p>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'terms'):
                $termsContent = trim((string)($brand['terms_content'] ?? ''));
                ?>
                <div class="ms-legal-card">
                    <a href="<?= e($homeUrl) ?>" class="ms-legal-back">← Back to Store</a>
                    <h1 class="ms-legal-title">Terms of Service</h1>
                    <div class="ms-legal-meta">Last updated for <?= e($pageTitle) ?></div>

                    <div class="ms-legal-content">
                        <?php if ($termsContent !== ''): ?>
                            <?= nl2br(e($termsContent)) ?>
                        <?php else: ?>
                            <p>By accessing and placing orders on <strong><?= e($pageTitle) ?></strong>, you agree to be bound by these Terms of Service.</p>
                            
                            <h3>1. Orders & Pricing</h3>
                            <p>All orders are subject to acceptance and product availability. Prices for items listed on our website are inclusive of applicable taxes unless explicitly stated otherwise.</p>

                            <h3>2. Delivery & Fulfillment</h3>
                            <p>We strive to dispatch all orders promptly. Delivery times may vary depending on destination location and logistics factors.</p>

                            <h3>3. Account Responsibility</h3>
                            <p>Customers are responsible for maintaining the confidentiality of their account details and phone credentials when accessing the store.</p>

                            <p>For questions or inquiries regarding these terms, please contact our support team on the <a href="<?= e(public_store_url($storeBiz, 'contact')) ?>" style="color:var(--ms-accent,#2563eb);text-decoration:underline;">Contact Us</a> page.</p>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'refund'):
                $refundContent = trim((string)($brand['refund_policy_content'] ?? ''));
                ?>
                <div class="ms-legal-card">
                    <a href="<?= e($homeUrl) ?>" class="ms-legal-back">← Back to Store</a>
                    <h1 class="ms-legal-title">Refund & Return Policy</h1>
                    <div class="ms-legal-meta">Customer Protection Policy for <?= e($pageTitle) ?></div>

                    <div class="ms-legal-content">
                        <?php if ($refundContent !== ''): ?>
                            <?= nl2br(e($refundContent)) ?>
                        <?php else: ?>
                            <p>At <strong><?= e($pageTitle) ?></strong>, customer satisfaction is our top priority. If you receive an item that is damaged, defective, or incorrect, we are here to assist you.</p>
                            
                            <h3>1. Eligibility for Returns & Replacements</h3>
                            <p>Items may be eligible for return or replacement if reported within the applicable return window from the date of delivery, provided they are in their original condition and packaging.</p>

                            <h3>2. Refund Processing</h3>
                            <p>Once your return is received and inspected, approved refunds will be credited back to your original method of payment or processed via UPI/direct bank transfer within 5–7 business days.</p>

                            <h3>3. How to Request a Return or Refund</h3>
                            <p>Please reach out directly to our support team through our <a href="<?= e(public_store_url($storeBiz, 'contact')) ?>" style="color:var(--ms-accent,#2563eb);text-decoration:underline;">Contact Us</a> page or message us on WhatsApp with your Order ID and photos of the item.</p>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($page === 'contact'):
                $carePhone = trim((string)($brand['customer_care_phone'] ?? $storeBiz['phone'] ?? ''));
                $careEmail = trim((string)($brand['customer_care_email'] ?? $storeBiz['email'] ?? ''));
                $careWhatsapp = preg_replace('/[^0-9]/', '', (string)($brand['contact_whatsapp'] ?? ''));
                $careNote = trim((string)($brand['contact_us_text'] ?? ''));
                $storeAddress = trim((string)($storeBiz['address'] ?? ''));
                if (!empty($storeBiz['city'])) $storeAddress .= ($storeAddress ? ', ' : '') . $storeBiz['city'];
                if (!empty($storeBiz['state'])) $storeAddress .= ($storeAddress ? ', ' : '') . $storeBiz['state'];
                if (!empty($storeBiz['pincode'])) $storeAddress .= ' - ' . $storeBiz['pincode'];
                if (!empty($storeBiz['country'])) $storeAddress .= ($storeAddress ? ', ' : '') . $storeBiz['country'];
                ?>
                <div class="ms-legal-card">
                    <a href="<?= e($homeUrl) ?>" class="ms-legal-back">← Back to Store</a>
                    <h1 class="ms-legal-title">Contact Us</h1>
                    <p class="ms-legal-subtitle">Have questions or need assistance with your order? We're here to help!</p>

                    <div class="ms-contact-grid">
                        <?php if ($carePhone !== ''): ?>
                            <div class="ms-contact-card">
                                <div class="ms-contact-icon">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                </div>
                                <div>
                                    <div class="ms-contact-label">Phone Support</div>
                                    <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $carePhone)) ?>" class="ms-contact-val"><?= e($carePhone) ?></a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($careEmail !== ''): ?>
                            <div class="ms-contact-card">
                                <div class="ms-contact-icon">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                                </div>
                                <div>
                                    <div class="ms-contact-label">Email Support</div>
                                    <a href="mailto:<?= e($careEmail) ?>" class="ms-contact-val"><?= e($careEmail) ?></a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($careWhatsapp !== ''): ?>
                            <div class="ms-contact-card ms-contact-card-wa">
                                <div class="ms-contact-icon ms-contact-icon-wa">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2z"/></svg>
                                </div>
                                <div>
                                    <div class="ms-contact-label">WhatsApp Support</div>
                                    <a href="https://wa.me/<?= e($careWhatsapp) ?>" target="_blank" rel="noopener" class="ms-contact-val ms-contact-val-wa">Chat on WhatsApp →</a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($storeAddress !== ''): ?>
                            <div class="ms-contact-card">
                                <div class="ms-contact-icon">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                </div>
                                <div>
                                    <div class="ms-contact-label">Store Location</div>
                                    <div class="ms-contact-val" style="color:#334155;cursor:default;"><?= e($storeAddress) ?></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($careNote !== ''): ?>
                            <div class="ms-contact-card">
                                <div class="ms-contact-icon">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                </div>
                                <div>
                                    <div class="ms-contact-label">Working Hours / Note</div>
                                    <div class="ms-contact-val" style="color:#334155;cursor:default;"><?= e($careNote) ?></div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
    <?php if (empty($storeNotFound)):
        $companyName = trim((string)($brand['footer_company_name'] ?? ''));
        if ($companyName === '') {
            $companyName = (string)$pageTitle;
        }
        $companyAddr = trim((string)($brand['footer_company_address'] ?? ''));
        if ($companyAddr === '') {
            $footerLocs = [];
            if (!empty($storeBiz['address'])) $footerLocs[] = $storeBiz['address'];
            if (!empty($storeBiz['city'])) $footerLocs[] = $storeBiz['city'];
            if (!empty($storeBiz['state'])) $footerLocs[] = $storeBiz['state'];
            if (!empty($storeBiz['pincode'])) $footerLocs[] = 'Pin Code: ' . $storeBiz['pincode'];
            $companyAddr = implode(",\n", $footerLocs);
        }
        $gstNo = trim((string)($brand['footer_gst_no'] ?? ''));
        $showNewsletter = !empty($brand['show_footer_newsletter']);
        $newsTitle = trim((string)($brand['footer_newsletter_title'] ?? 'Subscribe to our emails'));
        $newsSubtitle = trim((string)($brand['footer_newsletter_subtitle'] ?? 'Join our email list for exclusive offers and the latest news.'));
        $newsDisclaimer = trim((string)($brand['footer_newsletter_disclaimer'] ?? 'I hereby authorize you to send me SMS, messages, and promotional or informational communications.'));
        $poweredBy = trim((string)($brand['footer_powered_by'] ?? 'Shrine'));
        if ($poweredBy === '') {
            $poweredBy = 'Shrine';
        }
        $careWhatsapp = preg_replace('/[^0-9]/', '', (string)($brand['contact_whatsapp'] ?? $storeBiz['phone'] ?? ''));
        $showWhatsapp = !empty($brand['show_whatsapp_floating']) && ($careWhatsapp !== '');
        $waMsg = trim((string)($brand['whatsapp_floating_msg'] ?? 'Hi! I am browsing your online store and have a question.'));
        $logoPath = $brand['logo_path'] ?? null;
        $storeDisplayName = $brand['display_name'] ?: ($storeBiz['business_name'] ?? $pageTitle);
        ?>
        <div class="ms-footer-wave-wrap" aria-hidden="true">
            <svg class="ms-footer-wave-svg" viewBox="0 0 1440 100" preserveAspectRatio="none" fill="<?= e($brand['footer_bg_color'] ?: '#143d36') ?>">
                <path d="M0,45 C280,95 460,5 720,20 C980,35 1180,85 1440,25 L1440,100 L0,100 Z"></path>
            </svg>
        </div>
        <footer class="ms-footer">
            <div class="ms-footer-wrap">
                <div class="ms-footer-grid">
                    <!-- Column 1: Brand & Contact Info -->
                    <div class="ms-footer-col ms-footer-col-brand">
                        <?php if ($logoPath): ?>
                            <img src="<?= asset($logoPath) ?>" alt="<?= e($storeDisplayName) ?>" class="ms-footer-brand-logo">
                        <?php else: ?>
                            <div class="ms-footer-brand-title"><?= e($storeDisplayName) ?></div>
                        <?php endif; ?>
                        <div class="ms-footer-about-text">
                            <?= !empty($brand['about_us_content']) ? e(mb_substr(strip_tags($brand['about_us_content']), 0, 220)) : ('At ' . e($storeDisplayName) . ', we bring you a premium collection of carefully selected products, combining quality, value, and freshness for everyday living.') ?>
                        </div>
                        <div class="ms-footer-contact-info">
                            <?php $fPhone = $brand['phone'] ?: ($storeBiz['phone'] ?? ''); ?>
                            <?php if ($fPhone): ?>
                                <div class="ms-footer-contact-line"><strong>Phone:</strong> <a href="tel:<?= e($fPhone) ?>"><?= e($fPhone) ?></a></div>
                            <?php endif; ?>
                            <?php $fEmail = $brand['customer_care_email'] ?: ($storeBiz['email'] ?? ''); ?>
                            <?php if ($fEmail): ?>
                                <div class="ms-footer-contact-line"><strong>Email:</strong> <a href="mailto:<?= e($fEmail) ?>"><?= e($fEmail) ?></a></div>
                            <?php endif; ?>
                            <?php if ($gstNo !== ''): ?>
                                <div class="ms-footer-contact-line"><strong>GST:</strong> <?= e($gstNo) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Column 2: Our Company -->
                    <div class="ms-footer-col">
                        <h3 class="ms-footer-col-title">OUR COMPANY</h3>
                        <ul class="ms-footer-nav-list">
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'home')) ?>">Home</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'home')) ?>#items">All products</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'about')) ?>">About Us</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'contact')) ?>">Contact Us</a></li>
                        </ul>
                    </div>

                    <!-- Column 3: Customer Services -->
                    <div class="ms-footer-col">
                        <h3 class="ms-footer-col-title">CUSTOMER SERVICES</h3>
                        <ul class="ms-footer-nav-list">
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'privacy')) ?>">Privacy Policy</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'refund')) ?>">Refund Policy</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'terms')) ?>">Shipping Policy</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'terms')) ?>">Legal Notice</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'contact')) ?>">Contact Information</a></li>
                            <li class="ms-footer-nav-item"><a href="<?= e(public_store_url($storeBiz, 'terms')) ?>">Terms of Service</a></li>
                        </ul>
                    </div>

                    <!-- Column 4: Subscribe Our Newsletter -->
                    <div class="ms-footer-col ms-footer-col-news">
                        <h3 class="ms-footer-col-title"><?= strtoupper(e($newsTitle ?: 'SUBSCRIBE OUR NEWSLETTER')) ?></h3>
                        <p class="ms-footer-news-desc"><?= e($newsSubtitle ?: 'Get updates on new launches, exclusive deals.') ?></p>
                        <form id="msFooterNewsletterForm" class="ms-footer-news-form" method="post" action="<?= e(public_store_url($storeBiz, $page, $_GET)) ?>" onsubmit="return submitFooterNewsletter(event);">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="subscribe_newsletter">
                            <input type="email" name="email" class="ms-footer-email-input" placeholder="Email address" required autocomplete="email">
                            <button type="submit" class="ms-footer-signup-btn">SUBSCRIBE</button>
                            <?php if ($newsDisclaimer !== ''): ?>
                                <label class="ms-footer-disclaimer-wrap">
                                    <input type="checkbox" required checked>
                                    <span class="ms-footer-disclaimer-text"><?= e($newsDisclaimer) ?></span>
                                </label>
                            <?php endif; ?>
                            <div id="msFooterNewsletterMsg" style="display:none;font-size:13px;font-weight:600;margin-top:6px;"></div>
                        </form>
                        <?php
                        $footerFb = trim((string)($brand['footer_facebook_url'] ?? ''));
                        if ($footerFb === '') $footerFb = 'https://facebook.com';
                        $footerInsta = trim((string)($brand['footer_instagram_url'] ?? ''));
                        if ($footerInsta === '') $footerInsta = 'https://instagram.com';
                        $footerWa = trim((string)($brand['footer_whatsapp_url'] ?? ''));
                        if ($footerWa === '' && $careWhatsapp) {
                            $cleanWa = preg_replace('/[^0-9]/', '', $careWhatsapp);
                            if ($cleanWa !== '') $footerWa = 'https://wa.me/' . $cleanWa;
                        }
                        ?>
                        <div class="ms-footer-socials">
                            <a href="<?= e($footerFb) ?>" target="_blank" rel="noopener noreferrer" class="ms-footer-social-icon" aria-label="Facebook" title="Facebook">
                                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M22.675 0h-21.35C.597 0 0 .597 0 1.325v21.351C0 23.403.597 24 1.325 24H12.82v-9.294H9.692v-3.622h3.128V8.413c0-3.1 1.893-4.788 4.659-4.788 1.325 0 2.463.099 2.795.143v3.24l-1.918.001c-1.504 0-1.795.715-1.795 1.763v2.313h3.587l-.467 3.622h-3.12V24h6.116c.73 0 1.323-.597 1.323-1.325V1.325C24 .597 23.403 0 22.675 0z"/></svg>
                            </a>
                            <a href="<?= e($footerInsta) ?>" target="_blank" rel="noopener noreferrer" class="ms-footer-social-icon" aria-label="Instagram" title="Instagram">
                                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                            </a>
                            <?php if ($footerWa !== ''): ?>
                                <a href="<?= e($footerWa) ?>" target="_blank" rel="noopener noreferrer" class="ms-footer-social-icon" aria-label="WhatsApp" title="WhatsApp">
                                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2zm.04 16.48c-1.48 0-2.93-.4-4.2-1.15l-.3-.18-3.12.82.83-3.04-.2-.31c-.82-1.3-1.26-2.82-1.26-4.38 0-4.54 3.7-8.24 8.25-8.24 2.2 0 4.27.86 5.82 2.42a8.18 8.18 0 0 1 2.41 5.83c.02 4.54-3.68 8.23-8.23 8.23zm4.52-6.17c-.25-.12-1.47-.72-1.7-.81-.23-.08-.39-.12-.56.12-.17.25-.64.81-.79.97-.14.17-.29.19-.53.07-.25-.12-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.02-.38.11-.5.11-.11.25-.29.37-.43.12-.14.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.47c-.17 0-.43.06-.66.31-.22.25-.86.84-.86 2.05 0 1.21.88 2.38 1 2.54.12.17 1.73 2.65 4.2 3.71.59.25 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.14-1.18-.06-.12-.22-.19-.47-.31z"/></svg>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Bottom Bar with Dashed Divider & Payment Badges -->
                <div class="ms-footer-bottom-bar">
                    <div class="ms-footer-copy">
                        © <?= date('Y') ?> <?= e($storeDisplayName) ?>. All Rights Reserved.
                    </div>
                    <div class="ms-footer-payments-wrap">
                        <div class="ms-footer-pay-badges">
                            <!-- GPay -->
                            <span class="ms-pay-badge" title="Google Pay">
                                <svg width="34" height="15" viewBox="0 0 68 28" fill="none">
                                    <path d="M12.5 14.1v5.1H10.7V4.7h4.8c1.2 0 2.2.4 3 1.2.8.8 1.2 1.8 1.2 3 0 1.3-.4 2.3-1.2 3.1-.8.8-1.8 1.1-3 1.1h-3zm0-7.8v6.2h3.1c.7 0 1.3-.2 1.8-.7.5-.5.8-1.2.8-1.9 0-.8-.3-1.4-.8-1.9-.5-.5-1.1-.7-1.8-.7h-3.1zm11.9 4.3c1.3 0 2.3.4 3.1 1.1.8.7 1.2 1.7 1.2 3v4.5h-1.7v-1.4h-.1c-.7 1.1-1.7 1.7-2.9 1.7-1 0-1.9-.3-2.6-.9-.7-.6-1.1-1.4-1.1-2.3 0-1 .4-1.8 1.2-2.3.8-.6 1.8-.8 3.1-.8 1.1 0 2 .2 2.7.6v-.4c0-.7-.3-1.2-.8-1.7-.5-.4-1.1-.7-1.8-.7-.9 0-1.8.4-2.3 1.2l-1.5-.9c.8-1.2 2-1.8 3.7-1.8zm-2.4 6.8c0 .5.2.9.6 1.2.4.3.9.5 1.5.5.8 0 1.5-.3 2-1 .5-.6.8-1.3.8-2.1-.6-.5-1.4-.7-2.4-.7-.7 0-1.3.2-1.8.5-.5.4-.7.9-.7 1.6zm13.1-6.5l3.9 9.3-1.8 4.2h-1.8l1.4-3.1-4.2-10.4h1.9l2.8 7.2 2.6-7.2h2.2l-7 16.7" fill="#5F6368"/>
                                    <path d="M4.6 10.2v2.4h5.9c-.2 1.3-.8 2.4-1.8 3.1-1 1-2.4 1.5-4.1 1.5-3.3 0-6-2.7-6-6s2.7-6 6-6c1.5 0 2.9.6 3.9 1.6l1.7-1.7C8.8 3.7 6.8 3 4.6 3 1.2 3-1.5 5.7-1.5 9.1s2.7 6.1 6.1 6.1c1.8 0 3.2-.6 4.3-1.8 1.2-1.2 1.6-2.9 1.6-4.6 0-.5 0-.9-.1-1.3H4.6v2.7z" fill="#4285F4" transform="translate(1,0)"/>
                                    <path d="M4.6 15.2c1.7 0 3.1-.5 4.1-1.5l-1.9-1.5c-.6.4-1.3.6-2.2.6-1.7 0-3.1-1.1-3.6-2.7H-1v1.6c1.1 2.1 3.3 3.5 5.6 3.5z" fill="#34A853" transform="translate(1,0)"/>
                                    <path d="M1 10.1c-.1-.4-.2-.9-.2-1.3 0-.5.1-.9.2-1.3V5.9H-1C-1.6 7-2 8.1-2 9.3s.4 2.3 1 3.4L1 10.1z" fill="#FBBC05" transform="translate(1,0)"/>
                                    <path d="M4.6 4.7c1 0 1.9.3 2.6 1l2-2C8 2.5 6.4 1.8 4.6 1.8c-2.3 0-4.5 1.4-5.6 3.5l2 1.6c.5-1.6 1.9-2.7 3.6-2.7z" fill="#EA4335" transform="translate(1,0)"/>
                                </svg>
                            </span>

                            <!-- PhonePe -->
                            <span class="ms-pay-badge" style="background:#5f259f;" title="PhonePe">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="#ffffff">
                                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm3.64 8.79l-4.73 6.13c-.24.31-.62.48-1.02.48-.48 0-.91-.25-1.14-.66l-1.35-2.42c-.22-.39-.18-.88.1-1.23l2.84-3.52H8.38c-.46 0-.84-.38-.84-.84s.38-.84.84-.84h6.05c.46 0 .84.38.84.84 0 .22-.09.43-.25.59l-.38.47z"/>
                                </svg>
                            </span>

                            <!-- BHIM UPI -->
                            <span class="ms-pay-badge" title="BHIM UPI">
                                <svg width="34" height="15" viewBox="0 0 70 30" fill="none">
                                    <path d="M22 6l-8 18h6l8-18h-6z" fill="#097939"/>
                                    <path d="M14 6L6 24h6l8-18h-6z" fill="#005B9F"/>
                                    <path d="M30 6L22 24h6l8-18h-6z" fill="#F37021"/>
                                    <text x="36" y="21" font-family="Arial,sans-serif" font-weight="900" font-size="14" fill="#1e293b">UPI</text>
                                </svg>
                            </span>

                            <!-- Paytm -->
                            <span class="ms-pay-badge" title="Paytm">
                                <svg width="36" height="14" viewBox="0 0 80 24" fill="none">
                                    <path d="M0 6h6c3 0 5 1.5 5 4s-2 4-5 4H3v6H0V6zm3 6h3c1.5 0 2.5-.7 2.5-2S7.5 8 6 8H3v4z" fill="#002970"/>
                                    <path d="M14 10h3v10h-3v-1.5c-1 1.2-2.5 1.8-4 1.8-3 0-5-2-5-5s2-5 5-5c1.5 0 3 .6 4 1.8V10zm-3 8c1.8 0 3-1.3 3-3.2s-1.2-3.2-3-3.2-3 1.3-3 3.2 1.2 3.2 3 3.2z" fill="#002970"/>
                                    <path d="M23 10l-3 8-3-8h-3l4.5 11-1.5 4h3l7-15h-4z" fill="#002970"/>
                                    <path d="M30 6v4h2v2.5h-2V18c0 1 .5 1.5 1.5 1.5h1V22c-1 0-2.5 0-3.5-.8-1-.8-1.5-2-1.5-3.5v-5.2h-2V10h2V6h4.5z" fill="#00b9f5"/>
                                    <path d="M36 10h2.5v1.8c1-1.2 2.2-1.8 3.5-1.8 1.5 0 2.8.7 3.5 2 1-1.3 2.3-2 3.8-2 2.5 0 4.2 1.8 4.2 4.5V20H51v-5c0-1.5-.8-2.5-2-2.5s-2 1-2 2.5v5h-2.5v-5c0-1.5-.8-2.5-2-2.5s-2 1-2 2.5v5H36V10z" fill="#00b9f5"/>
                                </svg>
                            </span>

                            <!-- VISA -->
                            <span class="ms-pay-badge" title="VISA">
                                <svg width="34" height="14" viewBox="0 0 60 20" fill="none">
                                    <path d="M24.5 2.5L16.2 18H11L6.7 5.8C6.4 4.8 6.2 4.4 5.4 3.9 4 3.2 1.9 2.5 0 2.1L.5 0h8.6c1.1 0 2.1.7 2.3 2l2.2 11.5L18.8 0h5.7zm13-2.5L33 18h-5.2l4.5-18h5.2zm17.8 11.7c0-4.3-6-4.5-5.9-6.4 0-.6.6-1.2 1.8-1.3.6 0 2.2-.1 4 0.7l.7-3.4c-1-.4-2.3-.7-3.9-.7-4.1 0-7 2.2-7 5.3 0 2.3 2 3.6 3.6 4.4 1.6.8 2.2 1.3 2.2 2 0 1.1-1.3 1.6-2.5 1.6-1.7 0-2.6-.3-4-1l-.7 3.5c1.1.5 3.1.9 5.2.9 4.9 0 7.5-2.4 7.5-5.6zM46.7 18h4.8L48 0h-4.3c-1 0-1.8.6-2.2 1.5L33.3 18h5.5l1.1-3h6.8zm-5.8-5.7l2.8-7.6 1.6 7.6h-4.4z" fill="#1A1F71"/>
                                </svg>
                            </span>

                            <!-- RuPay -->
                            <span class="ms-pay-badge" title="RuPay">
                                <svg width="36" height="14" viewBox="0 0 75 22" fill="none">
                                    <text x="0" y="16" font-family="Arial,sans-serif" font-weight="900" font-style="italic" font-size="16" fill="#092F6B">RuPay</text>
                                    <path d="M58 4l6 7-6 7h6l6-7-6-7h-6z" fill="#F47920"/>
                                </svg>
                            </span>

                            <!-- Mastercard -->
                            <span class="ms-pay-badge" title="Mastercard">
                                <svg width="28" height="18" viewBox="0 0 36 24" fill="none">
                                    <circle cx="12" cy="12" r="10" fill="#EB001B"/>
                                    <circle cx="24" cy="12" r="10" fill="#F79E1B" fill-opacity="0.85"/>
                                </svg>
                            </span>
                        </div>
                        <button type="button" class="ms-footer-totop-btn" onclick="window.scrollTo({top:0,behavior:'smooth'})" aria-label="Scroll to Top" title="Back to top">↑</button>
                    </div>
                </div>
            </div>
        </footer>

        <!-- Floating WhatsApp Widget Button -->
        <?php if ($showWhatsapp): ?>
            <a href="https://wa.me/<?= e($careWhatsapp) ?>?text=<?= rawurlencode($waMsg) ?>" target="_blank" rel="noopener noreferrer" class="ms-wa-floating-btn" title="Chat with us on WhatsApp" aria-label="Chat on WhatsApp">
                <span class="ms-wa-badge"></span>
                <svg viewBox="0 0 24 24"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2zm.04 16.48c-1.48 0-2.93-.4-4.2-1.15l-.3-.18-3.12.82.83-3.04-.2-.31c-.82-1.3-1.26-2.82-1.26-4.38 0-4.54 3.7-8.24 8.25-8.24 2.2 0 4.27.86 5.82 2.42a8.18 8.18 0 0 1 2.41 5.83c.02 4.54-3.68 8.23-8.23 8.23zm4.52-6.17c-.25-.12-1.47-.72-1.7-.81-.23-.08-.39-.12-.56.12-.17.25-.64.81-.79.97-.14.17-.29.19-.53.07-.25-.12-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.02-.38.11-.5.11-.11.25-.29.37-.43.12-.14.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.12-.56-1.34-.76-1.84-.2-.48-.4-.42-.56-.43h-.47c-.17 0-.43.06-.66.31-.22.25-.86.84-.86 2.05 0 1.21.88 2.38 1 2.54.12.17 1.73 2.65 4.2 3.71.59.25 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.14-1.18-.06-.12-.22-.19-.47-.31z"/></svg>
            </a>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php if (empty($storeNotFound)):
    $cdLines = $drawerCart['lines'] ?? [];
    $cdLineCount = count($cdLines);
    $cdQty = (int) ($drawerCart['count'] ?? 0);
    $cdSub = (float) ($drawerCart['subtotal'] ?? 0);
    $cdTax = (float) ($drawerCart['tax'] ?? 0);
    $cdDelivery = (float) ($drawerCart['delivery_charge'] ?? 0);
    $cdTotal = (float) ($drawerCart['total'] ?? 0);
    $cdSavings = (float) ($drawerCart['total_savings'] ?? 0);
    $cdReturnPage = in_array($page, ['home', 'product', 'cart', 'checkout', 'thanks', 'orders', 'order', 'invoices', 'addresses', 'profile', 'privacy', 'contact', 'about', 'terms', 'refund'], true) ? $page : 'home';
    $cdReturnId = (int) ($_GET['id'] ?? 0);
    $cdReturnSku = trim((string) ($_GET['sku'] ?? ''));

    $cartShopper = is_array($storeShopper) ? $storeShopper : [];
    $savedLoc = get_storefront_delivery_location($bid);
    $locAddress = trim((string)($savedLoc['formatted'] ?? $cartShopper['address'] ?? ''));
    $locName = storefront_clean_person_name((string)($savedLoc['name'] ?? $cartShopper['name'] ?? ''));
    $locPhone = trim((string)($savedLoc['phone'] ?? $cartShopper['phone'] ?? ''));
    $locDisplay = !empty($savedLoc['display']) ? $savedLoc['display'] : (!empty($cartShopper['address']) ? (string) $cartShopper['address'] : 'Set delivery location');
    $hasDeliveryLoc = ($locAddress !== '');

    $osBuyNow = !empty($openBuyNowSummary);
    $osSrc = $osBuyNow ? ($buyNowCart ?? ['lines' => []]) : $drawerCart;
    $osLines = $osSrc['lines'] ?? [];
    $osLineCount = count($osLines);
    $osQty = (int) ($osSrc['count'] ?? 0);
    $osSub = (float) ($osSrc['subtotal'] ?? 0);
    $osTax = (float) ($osSrc['tax'] ?? 0);
    $osDelivery = (float) ($osSrc['delivery_charge'] ?? 0);
    $osTotal = (float) ($osSrc['total'] ?? 0);
    $osSavings = (float) ($osSrc['total_savings'] ?? 0);
    $osPromoDiscount = (float) ($osSrc['promo_discount'] ?? 0);
    $osCouponDiscount = (float) ($osSrc['coupon_discount'] ?? 0);
    $osCheckoutSave = $osPromoDiscount + $osCouponDiscount;
    $osAppliedCouponCode = (string) ($osSrc['applied_coupon_code'] ?? '');
    $osAppliedCouponId = (int) ($osSrc['applied_coupon_id'] ?? 0);
    $hasBuyNowSession = !empty($buyNowCart['lines']);
    $drawerCheckoutQuery = [];
    if ($hasBuyNowSession || !empty($_GET['buynow'])) {
        $drawerCheckoutQuery['buynow'] = '1';
    }
    foreach (['category_id', 'q', 'id'] as $pq) {
        if (!empty($_GET[$pq])) {
            $drawerCheckoutQuery[$pq] = $_GET[$pq];
        }
    }
    $drawerCheckoutActionUrl = public_store_url($storeBiz, $page, $drawerCheckoutQuery);
    $drawerCheckoutIsBuyNow = $hasBuyNowSession || !empty($osBuyNow) || !empty($_GET['buynow']);
    $drawerSigninReturn = $drawerCheckoutIsBuyNow ? 'buynow' : 'checkout';
    $drawerSigninUrl = public_store_signin_url($storeBiz, ['return' => $drawerSigninReturn]);
    $drawerSignupUrl = public_store_signin_url($storeBiz, ['mode' => 'signup', 'return' => $drawerSigninReturn]);
    ?>
<div class="ms-cart-overlay<?= !empty($openCartDrawer) ? ' is-open' : '' ?>" id="msCartOverlay"<?= empty($openCartDrawer) ? ' hidden' : '' ?> aria-hidden="<?= !empty($openCartDrawer) ? 'false' : 'true' ?>">
    <aside class="ms-cart-drawer" id="msCartDrawer" role="dialog" aria-labelledby="msCartTitle">
        
        <!-- STEP 1: MY CART (Screenshot 1) -->
        <div class="ms-cd-view-panel" id="msCartViewMain" style="display:<?= !empty($openOrderSummaryDirect) ? 'none' : 'flex' ?>;flex-direction:column;height:100%;">
            <div class="ms-cd-head">
                <button type="button" class="ms-cd-btn-circle" id="msCartClose" aria-label="Close cart">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
                <div class="ms-cd-title" id="msCartTitle">My cart <span>( <?= $cdLineCount ?> items, <?= $cdQty ?> Qty)</span></div>
            </div>

            <?php if (!empty($brand['show_location'])): ?>
                <div class="ms-cd-delivery-bar" onclick="openLocationDrawerFromCart()">
                    <div style="display:flex;align-items:center;gap:8px;min-width:0;flex:1;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-5.4 7-11a7 7 0 10-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        <span class="ms-cd-delivery-text">Delivery to <?= e($locDisplay) ?></span>
                    </div>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6"/></svg>
                </div>
            <?php endif; ?>

            <div class="ms-cd-body">
                <?php if (!$cdLines): ?>
                    <div class="ms-cd-empty">Your cart is empty.</div>
                <?php else: ?>
                    <?php foreach ($cdLines as $line):
                        $p = $line['product'];
                        $pid = (int) $p['id'];
                        $lineVid = (int) ($line['variant_id'] ?? 0);
                        $qty = (int) $line['qty'];
                        $stock = (int) ($line['stock'] ?? ($p['stock_quantity'] ?? 0));
                        $img = sf_product_image($p['image_path'] ?? null);
                        $lineSize = trim((string) ($line['size'] ?? ''));
                        $lineColour = trim((string) ($line['colour'] ?? ''));
                        $pAttr = '';
                        if ($lineSize !== '' || $lineColour !== '') {
                            $pAttr = ($lineSize !== '' ? 'Size: ' . $lineSize : '') . ($lineSize !== '' && $lineColour !== '' ? ' · ' : '') . ($lineColour !== '' ? 'Colour: ' . $lineColour : '');
                        }
                        if ($pAttr === '') {
                            $dispInfo = storefront_parse_product_display_info($p, $bid);
                            $pAttr = $dispInfo['attrText'] ?: trim((string)($p['sales_description'] ?? $p['description'] ?? ''));
                        }
                        $unitPrice = (float) $line['unit_price'];
                        $lineMrp = (float) ($line['mrp'] ?? $p['mrp'] ?? 0);
                        $lineSaving = ($lineMrp > $unitPrice) ? ($lineMrp - $unitPrice) : 0;
                        ?>
                        <div class="ms-cd-item">
                            <div class="ms-cd-thumb">
                                <?php if ($img): ?>
                                    <img src="<?= e($img) ?>" alt="">
                                <?php else: ?>
                                    <span></span>
                                <?php endif; ?>
                            </div>
                            <div class="ms-cd-info">
                                <div class="ms-cd-name"><?= e((string) $p['name']) ?></div>
                                <?php if ($pAttr !== ''): ?>
                                    <div class="ms-cd-meta"><?= e($pAttr) ?></div>
                                <?php endif; ?>
                                <div class="ms-cd-price-row">
                                    <span class="ms-cd-price"><?= sf_money($currency, $unitPrice) ?></span>
                                    <?php if ($lineMrp > $unitPrice): ?>
                                        <span class="ms-cd-mrp"><?= sf_money($currency, $lineMrp) ?></span>
                                        <span class="ms-cd-item-save">Save <?= sf_money($currency, $lineSaving) ?></span>
                                    <?php endif; ?>
                                </div>
                                <form method="post" class="ms-cd-remove">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_cart">
                                    <input type="hidden" name="product_id" value="<?= $pid ?>">
                                    <input type="hidden" name="variant_id" value="<?= $lineVid ?>">
                                    <input type="hidden" name="qty" value="0">
                                    <input type="hidden" name="return_page" value="<?= e($cdReturnPage) ?>">
                                    <?php if ($cdReturnPage === 'product'): ?>
                                        <input type="hidden" name="return_sku" value="<?= e($cdReturnSku) ?>">
                                        <input type="hidden" name="return_id" value="<?= $cdReturnId ?>">
                                    <?php endif; ?>
                                    <button type="submit">Remove</button>
                                 </form>
                             </div>
                             <div class="ms-cd-stepper">
                                 <form method="post">
                                     <?= csrf_field() ?>
                                     <input type="hidden" name="action" value="update_cart">
                                     <input type="hidden" name="product_id" value="<?= $pid ?>">
                                     <input type="hidden" name="variant_id" value="<?= $lineVid ?>">
                                     <input type="hidden" name="qty" value="<?= max(0, $qty - 1) ?>">
                                     <input type="hidden" name="return_page" value="<?= e($cdReturnPage) ?>">
                                     <?php if ($cdReturnPage === 'product'): ?>
                                         <input type="hidden" name="return_sku" value="<?= e($cdReturnSku) ?>">
                                         <input type="hidden" name="return_id" value="<?= $cdReturnId ?>">
                                     <?php endif; ?>
                                     <button type="submit" aria-label="Decrease quantity">−</button>
                                 </form>
                                 <span><?= $qty ?></span>
                                 <form method="post">
                                     <?= csrf_field() ?>
                                     <input type="hidden" name="action" value="update_cart">
                                     <input type="hidden" name="product_id" value="<?= $pid ?>">
                                     <input type="hidden" name="variant_id" value="<?= $lineVid ?>">
                                     <input type="hidden" name="qty" value="<?= min($stock, $qty + 1) ?>">
                                     <input type="hidden" name="return_page" value="<?= e($cdReturnPage) ?>">
                                     <?php if ($cdReturnPage === 'product'): ?>
                                         <input type="hidden" name="return_sku" value="<?= e($cdReturnSku) ?>">
                                         <input type="hidden" name="return_id" value="<?= $cdReturnId ?>">
                                     <?php endif; ?>
                                     <button type="submit" aria-label="Increase quantity" <?= $qty >= $stock ? 'disabled' : '' ?>>+</button>
                                 </form>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="ms-cd-summary" id="msCartSummary">
                        <div class="ms-cd-summary-title">Summary</div>
                        <div class="ms-cd-row"><span>Sub Total (Tax Excluded)</span><span><?= sf_money($currency, $cdSub) ?></span></div>
                        <div class="ms-cd-row"><span>Delivery Charge</span><span class="<?= $cdDelivery > 0 ? 'ms-cd-delivery' : 'ms-cd-free' ?>" id="msCdDeliveryText"><?= $cdDelivery > 0 ? ('+ ' . sf_money($currency, $cdDelivery)) : 'Free' ?></span></div>
                        <div class="ms-cd-row"><span>Tax</span><span><?= sf_money($currency, $cdTax) ?></span></div>
                        <div class="ms-cd-row ms-cd-pay"><span>To be Paid</span><span><?= sf_money($currency, $cdTotal) ?></span></div>
                    </div>

                    <?php if ($cdSavings > 0): ?>
                        <div class="ms-cd-savings-strip">You have saved <?= sf_money($currency, $cdSavings) ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="ms-cd-foot">
                <div class="ms-cd-foot-left">
                    <div class="ms-cd-foot-total"><?= sf_money($currency, $cdTotal) ?></div>
                    <?php if ($cdLines): ?>
                        <button type="button" class="ms-cd-summary-link" id="msCartSummaryLink">View summary details</button>
                    <?php endif; ?>
                </div>
                <?php if ($cdLines): ?>
                    <button type="button" class="ms-cd-checkout-btn" onclick="goToCartOrderSummary()">Proceed to Buy</button>
                <?php else: ?>
                    <a class="ms-cd-checkout-btn" href="<?= e($homeUrl) ?>">Start shopping</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- STEP 2: ORDER SUMMARY (Screenshot 2) -->
        <div class="ms-cd-view-panel" id="msCartViewOrderSummary" style="display:<?= !empty($openOrderSummaryDirect) ? 'flex' : 'none' ?>;flex-direction:column;height:100%;">
            <?php if (!empty($flashError) || !empty($flashWarning)): ?>
                <div style="padding:10px 14px 0;flex-shrink:0;">
                    <?php if (!empty($flashError)): ?>
                        <div class="ms-alert ms-err" style="margin:0;"><?= e($flashError) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($flashWarning)): ?>
                        <div class="ms-alert" style="margin:0;background:#fffbeb;border:1px solid #fcd34d;color:#92400e;padding:10px 12px;border-radius:8px;font-size:13px;font-weight:600;"><?= e($flashWarning) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="ms-cd-head">
                <button type="button" class="ms-cd-btn-circle" onclick="<?= !empty($osBuyNow) ? 'closeBuyNowSummary()' : 'goToCartMainView()' ?>" aria-label="<?= !empty($osBuyNow) ? 'Close' : 'Back to cart' ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                </button>
                <div class="ms-cd-title">Order Summary</div>
            </div>

            <div class="ms-cd-body">
                <!-- Deliver to Section -->
                <div class="ms-cd-deliver-section" onclick="openLocationDrawerFromCheckout('<?= !empty($osBuyNow) ? 'buynow' : 'cart' ?>')">
                    <div class="ms-cd-deliver-head">
                        <div style="display:flex;align-items:center;gap:8px;font-weight:700;font-size:14px;color:#0f172a;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-5.4 7-11a7 7 0 10-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                            <span>Deliver to</span>
                        </div>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18l6-6-6-6"/></svg>
                    </div>
                    <div class="ms-cd-deliver-name"><?= e($locName ?: 'Add Delivery Address') ?></div>
                    <div class="ms-cd-deliver-addr"><?= e($locAddress ?: 'Tap here to add your delivery location') ?></div>
                    <?php if ($locPhone !== ''): ?>
                        <div class="ms-cd-deliver-phone">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            <span><?= e($locPhone) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Items in this Order (compact: name, qty, price only) -->
                <?php if ($osLines): ?>
                    <div class="ms-cd-os-items" style="background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:12px;margin-bottom:14px;">
                        <div style="font-size:13px;font-weight:700;color:#0f172a;margin-bottom:10px;display:flex;align-items:center;justify-content:space-between;">
                            <span>Order Items (<?= $osLineCount ?>)</span>
                            <span style="font-size:12px;color:#64748b;font-weight:600;"><?= $osQty ?> Qty</span>
                        </div>
                        <?php foreach ($osLines as $line):
                            $p = $line['product'];
                            $img = sf_product_image($p['image_path'] ?? null);
                            $uPrice = (float)$line['unit_price'];
                            $lQty = (int)$line['qty'];
                            $lTotal = $uPrice * $lQty;
                        ?>
                            <div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid #f1f5f9;">
                                <div style="width:44px;height:44px;border-radius:6px;background:#f8fafc;border:1px solid #e2e8f0;display:flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0;">
                                    <?php if ($img): ?>
                                        <img src="<?= e($img) ?>" alt="" style="width:100%;height:100%;object-fit:cover;">
                                    <?php else: ?>
                                        <span style="font-size:18px;">📦</span>
                                    <?php endif; ?>
                                </div>
                                <div style="flex:1;min-width:0;">
                                    <div style="font-size:13px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e((string)$p['name']) ?></div>
                                    <?php
                                        $osSize = trim((string)($line['size'] ?? ''));
                                        $osColour = trim((string)($line['colour'] ?? ''));
                                    ?>
                                    <?php if ($osSize !== '' || $osColour !== ''): ?>
                                        <div style="font-size:11px;color:#475569;font-weight:600;">
                                            <?= $osSize !== '' ? 'Size: ' . e($osSize) : '' ?><?= ($osSize !== '' && $osColour !== '') ? ' · ' : '' ?><?= $osColour !== '' ? 'Colour: ' . e($osColour) : '' ?>
                                        </div>
                                    <?php endif; ?>
                                    <div style="font-size:12px;color:#64748b;"><?= sf_money($currency, $uPrice) ?> × <?= $lQty ?></div>
                                </div>
                                <div style="font-size:13px;font-weight:800;color:#0f172a;white-space:nowrap;"><?= sf_money($currency, $lTotal) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Coupon code -->
                <div class="ms-cd-coupon-box" id="msStoreCouponBox">
                    <label class="ms-cd-coupon-label" for="msStoreCouponCode">Have a coupon code?</label>
                    <div class="ms-cd-coupon-row">
                        <input type="text" id="msStoreCouponCode" class="ms-cd-coupon-input" placeholder="Enter code" value="<?= e($osAppliedCouponCode) ?>" autocomplete="off" spellcheck="false">
                        <button type="button" class="ms-cd-coupon-apply" id="msStoreCouponApplyBtn" onclick="applyStoreCouponCode()">Apply</button>
                    </div>
                    <div id="msStoreCouponApplied" class="ms-cd-coupon-applied" style="<?= $osAppliedCouponCode !== '' ? '' : 'display:none;' ?>">
                        <span>Applied: <strong id="msStoreCouponAppliedCode"><?= e($osAppliedCouponCode) ?></strong></span>
                        <button type="button" class="ms-cd-coupon-remove" onclick="removeStoreCouponCode()">Remove</button>
                    </div>
                    <div id="msStoreCouponError" class="ms-cd-coupon-error" style="display:none;"></div>
                </div>

                <!-- Summary -->
                <div class="ms-cd-summary" style="padding-top:14px;">
                    <div class="ms-cd-summary-title">Summary</div>
                    <div class="ms-cd-row"><span>Sub Total (Tax Excluded)</span><span id="msOsSubtotalText"><?= sf_money($currency, $osSub) ?></span></div>
                    <div class="ms-cd-row" id="msOsPromoRow" style="<?= $osPromoDiscount > 0 ? '' : 'display:none;' ?>">
                        <span>Promotion savings</span>
                        <span id="msOsPromoText" style="color:#047857;font-weight:700;">− <?= sf_money($currency, $osPromoDiscount) ?></span>
                    </div>
                    <div class="ms-cd-row" id="msOsCouponRow" style="<?= $osCouponDiscount > 0 ? '' : 'display:none;' ?>">
                        <span>Coupon savings</span>
                        <span id="msOsCouponText" style="color:#047857;font-weight:700;">− <?= sf_money($currency, $osCouponDiscount) ?></span>
                    </div>
                    <div class="ms-cd-row"><span>Delivery Charge</span><span class="<?= $osDelivery > 0 ? 'ms-cd-delivery' : 'ms-cd-free' ?>" id="msOsDeliveryText"><?= $osDelivery > 0 ? ('+ ' . sf_money($currency, $osDelivery)) : 'Free' ?></span></div>
                    <div class="ms-cd-row"><span>Tax</span><span id="msOsTaxText"><?= sf_money($currency, $osTax) ?></span></div>
                    <div class="ms-cd-row ms-cd-pay">
                        <span>To be Paid</span>
                        <span style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end;">
                            <span id="msOsCheckoutSaveBadge" class="ms-cd-checkout-save-badge" style="<?= $osCheckoutSave > 0 ? '' : 'display:none;' ?>">
                                You saved <strong id="msOsCheckoutSaveAmount"><?= sf_money($currency, $osCheckoutSave) ?></strong>
                            </span>
                            <span id="msOsTotalText"><?= sf_money($currency, $osTotal) ?></span>
                        </span>
                    </div>
                </div>

                <?php if ($osSavings > 0): ?>
                    <div class="ms-cd-savings-strip">You have saved <?= sf_money($currency, $osSavings) ?> on MRP</div>
                <?php endif; ?>

                <!-- Payment Method Selector Section -->
                <?php
                $activeDrawerMethods = $storePaymentMethods;
                $firstKey = array_key_first($activeDrawerMethods);
                $firstOpt = $activeDrawerMethods[$firstKey];
                ?>
                <div class="ms-cd-pm-section" id="msDrawerPmSection">
                    <div class="ms-cd-pm-head">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                        <span>Payment Method</span>
                    </div>
                    <div class="ms-cd-pm-options">
                        <?php foreach ($activeDrawerMethods as $mKey => $mInfo): 
                            $isSel = ($mKey === $firstKey);
                        ?>
                            <label class="ms-cd-pm-option <?= $isSel ? 'is-selected' : '' ?>" onclick="selectDrawerPaymentMethod('<?= e($mKey) ?>', '<?= e(addslashes($mInfo['label'])) ?>', this)">
                                <input type="radio" name="drawer_pm_choice" value="<?= e($mKey) ?>" <?= $isSel ? 'checked' : '' ?>>
                                <div class="ms-cd-pm-icon"><?= $mInfo['icon'] ?></div>
                                <div class="ms-cd-pm-text">
                                    <div class="ms-cd-pm-name"><?= e($mInfo['name']) ?></div>
                                    <div class="ms-cd-pm-desc"><?= e($mInfo['desc']) ?></div>
                                </div>
                                <div class="ms-cd-pm-radio"></div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($brand['payment_instructions'])): ?>
                        <div style="font-size:12px;color:#64748b;margin-top:10px;padding:8px 12px;background:#f8fafc;border-radius:6px;border:1px solid #e2e8f0;line-height:1.4;">
                            ℹ️ <?= e($brand['payment_instructions']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <form method="post" id="msDrawerCheckoutForm" action="<?= e($drawerCheckoutActionUrl) ?>" onsubmit="return handleCheckoutSubmit(event, this)">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="place_order">
                <?php if ($drawerCheckoutIsBuyNow): ?>
                    <input type="hidden" name="checkout_mode" value="buynow">
                <?php endif; ?>
                <input type="hidden" name="name" value="<?= e($locName) ?>">
                <input type="hidden" name="phone" value="<?= e($locPhone) ?>">
                <input type="hidden" name="email" value="<?= e((string) ($cartShopper['email'] ?? '')) ?>">
                <input type="hidden" name="address" value="<?= e($locAddress) ?>">
                <input type="hidden" name="payment_method" id="msDrawerSelectedPaymentMethod" value="<?= e($firstKey) ?>">
                <input type="hidden" name="razorpay_order_id" id="msDrawerRzpOrderId" value="">
                <input type="hidden" name="razorpay_payment_id" id="msDrawerRzpPaymentId" value="">
                <input type="hidden" name="razorpay_signature" id="msDrawerRzpSignature" value="">
                <input type="hidden" name="coupon_id" id="msDrawerCouponId" value="<?= $osAppliedCouponId ?>">
                <input type="hidden" name="coupon_code" id="msDrawerCouponCode" value="<?= e($osAppliedCouponCode) ?>">
                <input type="hidden" name="checkout_as_guest" id="msDrawerCheckoutAsGuest" value="0">

                <div class="ms-cd-foot">
                    <div class="ms-cd-foot-left" onclick="scrollToPaymentSection()" style="cursor:pointer;" title="Tap to change payment method">
                        <div class="ms-cd-pay-title" id="msDrawerPayTitle"><?= e($firstOpt['label']) ?></div>
                        <div class="ms-cd-pay-sub" style="color:#2563eb;font-weight:600;">Change Method ⌵</div>
                    </div>
                    <button type="submit" class="ms-cd-checkout-btn" id="msDrawerPlaceOrderBtn">Place Order</button>
                </div>
            </form>
        </div>

    </aside>
</div>

<div class="ms-cart-overlay<?= !empty($openAccountDrawer) ? ' is-open' : '' ?>" id="msAccountOverlay"<?= empty($openAccountDrawer) ? ' hidden' : '' ?> aria-hidden="<?= !empty($openAccountDrawer) ? 'false' : 'true' ?>">
    <button type="button" class="ms-cd-close" id="msAccountClose" aria-label="Close account">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
    <aside class="ms-cart-drawer" id="msAccountDrawer" role="dialog" aria-labelledby="msAccountTitle">
        <div class="ms-acc-head">
            <div class="ms-acc-title" id="msAccountTitle">Account</div>
        </div>
        <div class="ms-acc-body">
            <div class="ms-acc-block">
                <?php if (!empty($storeShopper)):
                    $accName = storefront_clean_person_name((string) ($storeShopper['name'] ?? ''));
                    if ($accName === '') {
                        $accName = explode('@', (string) ($storeShopper['email'] ?? 'customer'))[0];
                    }
                    ?>
                    <div class="ms-acc-user">
                        <div>
                            <div class="ms-acc-user-name"><?= e($accName) ?></div>
                            <?php if (!empty($storeShopper['email'])): ?>
                                <div class="ms-acc-user-email"><?= e((string) $storeShopper['email']) ?></div>
                            <?php endif; ?>
                        </div>
                        <a class="ms-acc-edit" href="<?= e(public_store_url($storeBiz, 'profile')) ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
                            Edit
                        </a>
                    </div>
                <?php else: ?>
                    <div class="ms-acc-h">Welcome</div>
                    <p class="ms-acc-sub">Sign in to <?= e($pageTitle) ?></p>
                    <a class="ms-acc-signin" href="<?= e(public_store_signin_url($storeBiz)) ?>">Sign In</a>
                <?php endif; ?>
            </div>

            <?php if (!empty($storeShopper)): ?>
            <div class="ms-acc-block">
                <div class="ms-acc-sec">General</div>
                <a class="ms-acc-link" href="<?= e(public_store_url($storeBiz, 'orders')) ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                    <span>Orders</span>
                </a>
                <a class="ms-acc-link" href="<?= e(public_store_url($storeBiz, 'invoices')) ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/></svg>
                    <span>Invoices</span>
                </a>
                <a class="ms-acc-link" href="<?= e(public_store_url($storeBiz, 'addresses')) ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5.4 7-11a7 7 0 10-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.4"/></svg>
                    <span>Addresses</span>
                </a>
            </div>
            <?php endif; ?>

            <div class="ms-acc-block">
                <div class="ms-acc-sec">Explore</div>
                <a class="ms-acc-link" href="<?= e($homeUrl) ?>" data-acc-close="1">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11.5L12 4l8 7.5"/><path d="M6 10.5V20h12v-9.5"/></svg>
                    <span>Home</span>
                </a>
                <a class="ms-acc-link" href="<?= e($homeUrl) ?>#msCategories" data-acc-close="1" id="msAccountCatsLink">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7.5" height="7.5" rx="1.2"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.2"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.2"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.2"/></svg>
                    <span>All Categories</span>
                </a>
            </div>
        </div>
        <?php if (!empty($storeShopper)): ?>
        <div class="ms-acc-foot">
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="storefront_signout">
                <button type="submit" class="ms-acc-logout">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.36 6.64a9 9 0 11-12.73 0M12 2v10"/></svg>
                    <span>Log out</span>
                </button>
            </form>
        </div>
        <?php endif; ?>
    </aside>
</div>

<div class="ms-cart-overlay" id="msLocationOverlay" hidden aria-hidden="true">
    <aside class="ms-cart-drawer" id="msLocationDrawer" role="dialog" aria-labelledby="msLocTitle" style="max-width:460px;">
        <!-- Header (Dynamic based on View 1 or View 2) -->
        <div class="ms-loc-head" id="msLocHead">
            <button type="button" class="ms-loc-head-btn" id="msLocTopActionBtn" aria-label="Close">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
            <div class="ms-loc-head-title" id="msLocTitle">Set Delivery Location</div>
        </div>

        <div class="ms-loc-body">
            <!-- View 1: Graphic Illustration & "Add Address" Button (Screenshot 2) -->
            <div class="ms-loc-prompt" id="msLocPromptView">
                <div class="ms-loc-art-wrap">
                    <svg viewBox="0 0 200 200" width="160" height="160" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <!-- Soft background clouds & dots -->
                        <circle cx="100" cy="100" r="75" fill="#f8fafc"/>
                        <circle cx="55" cy="65" r="2.5" fill="#cbd5e1"/>
                        <circle cx="145" cy="55" r="2" fill="#cbd5e1"/>
                        <circle cx="150" cy="140" r="3" fill="#cbd5e1"/>
                        <path d="M40 145 C60 140, 75 148, 95 145 C115 142, 135 148, 160 145" stroke="#e2e8f0" stroke-width="2" stroke-linecap="round"/>
                        
                        <!-- Secondary Pins in background -->
                        <g transform="translate(56, 62) scale(0.65)" opacity="0.6">
                            <path d="M40 0 C17.9 0 0 17.9 0 40 C0 70 40 100 40 100 C40 100 80 70 80 40 C80 17.9 62.1 0 40 0 Z" fill="#94a3b8"/>
                            <circle cx="40" cy="38" r="18" fill="#ffffff"/>
                        </g>
                        <g transform="translate(108, 72) scale(0.6)" opacity="0.6">
                            <path d="M40 0 C17.9 0 0 17.9 0 40 C0 70 40 100 40 100 C40 100 80 70 80 40 C80 17.9 62.1 0 40 0 Z" fill="#94a3b8"/>
                            <circle cx="40" cy="38" r="18" fill="#ffffff"/>
                        </g>

                        <!-- Main Central Map Pin with Plus icon -->
                        <g transform="translate(70, 36)">
                            <path d="M30 0 C13.4 0 0 13.4 0 30 C0 55 30 84 30 84 C30 84 60 55 60 30 C60 13.4 46.6 0 30 0 Z" fill="#818cf8" opacity="0.15"/>
                            <path d="M30 4 C15.6 4 4 15.6 4 30 C4 52 30 78 30 78 C30 78 56 52 56 30 C56 15.6 44.4 4 30 4 Z" fill="#64748b"/>
                            <circle cx="30" cy="28" r="14" fill="#ffffff"/>
                            <!-- Add/Plus circle badge -->
                            <circle cx="48" cy="12" r="10" fill="#94a3b8"/>
                            <path d="M48 7v10M43 12h10" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round"/>
                        </g>
                        <!-- Base shadow -->
                        <ellipse cx="100" cy="155" rx="30" ry="6" fill="#cbd5e1" opacity="0.6"/>
                    </svg>
                </div>
                <div class="ms-loc-prompt-title">Add Delivery Location</div>
                <div class="ms-loc-prompt-sub">Let us know where we should send your orders</div>
                <button type="button" class="ms-loc-btn" id="msBtnOpenAddressForm">Add Address</button>
            </div>

            <!-- View 2: Address Details Form (Screenshot 1) -->
            <?php
            $savedLoc = get_storefront_delivery_location($bid);
            $prefillName = $savedLoc['name'] ?? storefront_clean_person_name((string)($storeShopper['name'] ?? ''));
            $prefillPhone = $savedLoc['phone'] ?? (string)($storeShopper['phone'] ?? '');
            $prefillDoor = $savedLoc['door_no'] ?? '';
            $prefillStreet = $savedLoc['street_area'] ?? '';
            $prefillCity = $savedLoc['city'] ?? '';
            $prefillState = $savedLoc['state'] ?? 'West Bengal';
            $prefillPincode = $savedLoc['pincode'] ?? '';
            $indianStates = [
                'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh',
                'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana',
                'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep',
                'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry',
                'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'
            ];
            ?>
            <div class="ms-loc-form-view" id="msLocFormView" style="display:none;">
                <form method="post" id="msDeliveryAddressForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_delivery_location">
                    <input type="hidden" name="return_page" value="<?= e($page) ?>">

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">Name<span class="ms-req">*</span></label>
                        <input type="text" name="name" class="ms-loc-input" required value="<?= e($prefillName) ?>">
                    </div>

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">Door No/Floor/Apartments<span class="ms-req">*</span></label>
                        <input type="text" name="door_no" class="ms-loc-input" required value="<?= e($prefillDoor) ?>">
                    </div>

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">Street/Area/Landmark<span class="ms-req">*</span></label>
                        <input type="text" name="street_area" class="ms-loc-input" required value="<?= e($prefillStreet) ?>">
                    </div>

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">City<span class="ms-req">*</span></label>
                        <input type="text" name="city" class="ms-loc-input" required value="<?= e($prefillCity) ?>">
                    </div>

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">Country<span class="ms-req">*</span></label>
                        <input type="text" name="country" class="ms-loc-input" readonly value="India">
                    </div>

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">State/Union Territory<span class="ms-req">*</span></label>
                        <select name="state" class="ms-loc-select" required>
                            <?php foreach ($indianStates as $st): ?>
                                <option value="<?= e($st) ?>" <?= ($st === $prefillState) ? 'selected' : '' ?>><?= e($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">ZIP/Postal Code<span class="ms-req">*</span></label>
                        <input type="text" name="pincode" class="ms-loc-input" required value="<?= e($prefillPincode) ?>">
                    </div>

                    <div class="ms-loc-form-group">
                        <label class="ms-loc-label">Mobile Number<span class="ms-req">*</span></label>
                        <input type="tel" name="phone" class="ms-loc-input" required value="<?= e($prefillPhone) ?>">
                    </div>

                    <button type="submit" class="ms-loc-btn ms-loc-save-btn">Save Address</button>
                </form>
            </div>
        </div>
    </aside>
</div>
<?php endif; ?>

<!-- Checkout: Sign in / Create account / Guest (shown when Place Order clicked while not signed in) -->
<div class="ms-confirm-modal-overlay" id="msCheckoutAuthModal" hidden aria-hidden="true">
    <div class="ms-confirm-dialog ms-checkout-auth-dialog" role="dialog" aria-modal="true" aria-labelledby="msCheckoutAuthTitle">
        <h3 class="ms-confirm-title" id="msCheckoutAuthTitle">Continue checkout</h3>
        <p class="ms-confirm-msg">Sign in or create an account to save your orders. You can also continue as guest with your delivery details.</p>
        <div class="ms-checkout-auth-actions">
            <a href="<?= e(!empty($storeCheckoutSigninUrl) ? $storeCheckoutSigninUrl : public_store_signin_url($storeBiz ?? null, ['return' => !empty($_GET['buynow']) ? 'buynow' : 'checkout'])) ?>" class="ms-checkout-auth-btn ms-checkout-auth-btn-primary" id="msCheckoutAuthSigninBtn" data-checkout-auth="signin">Sign In</a>
            <a href="<?= e(!empty($storeCheckoutSignupUrl) ? $storeCheckoutSignupUrl : public_store_signin_url($storeBiz ?? null, ['mode' => 'signup', 'return' => !empty($_GET['buynow']) ? 'buynow' : 'checkout'])) ?>" class="ms-checkout-auth-btn ms-checkout-auth-btn-primary ms-checkout-auth-btn-outline" id="msCheckoutAuthSignupBtn" data-checkout-auth="signup">Create account</a>
            <button type="button" class="ms-checkout-auth-btn ms-checkout-auth-btn-guest" onclick="continueGuestCheckoutFromAuthModal()">Continue as Guest</button>
            <button type="button" class="ms-checkout-auth-btn ms-checkout-auth-btn-cancel" onclick="closeCheckoutAuthModal(true)">Cancel</button>
        </div>
    </div>
</div>

<!-- Place Order Confirmation Modal (Reference Confirm Dialog) -->
<div class="ms-confirm-modal-overlay" id="msConfirmOrderModal" hidden aria-hidden="true">
    <div class="ms-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="msConfirmOrderTitle">
        <h3 class="ms-confirm-title" id="msConfirmOrderTitle">Confirm</h3>
        <p class="ms-confirm-msg">Do you wish to proceed ?</p>
        <div class="ms-confirm-actions">
            <button type="button" class="ms-confirm-btn-cancel" onclick="closeConfirmOrderModal()">Cancel</button>
            <button type="button" class="ms-confirm-btn-proceed" id="msConfirmProceedBtn" onclick="proceedConfirmOrder()">Proceed</button>
        </div>
    </div>
</div>

<!-- Cancel Order Confirmation Modal -->
<div class="ms-confirm-modal-overlay" id="msCancelOrderModal" hidden aria-hidden="true">
    <div class="ms-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="msCancelOrderTitle">
        <h3 class="ms-confirm-title" id="msCancelOrderTitle" style="color:#e11d48;">Cancel Order</h3>
        <p class="ms-confirm-msg">Are you sure you want to cancel this order?</p>
        <div class="ms-confirm-actions">
            <button type="button" class="ms-confirm-btn-cancel" onclick="closeCancelOrderModal()">Keep Order</button>
            <button type="button" class="ms-confirm-btn-proceed" id="msCancelProceedBtn" style="background:#e11d48;" onclick="proceedCancelOrder()">Yes, Cancel</button>
        </div>
    </div>
</div>

<form method="post" id="msCancelOrderForm" style="display:none;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="cancel_order">
    <input type="hidden" name="order_id" value="">
    <input type="hidden" name="order_number" value="">
</form>

<div class="sf-variant-modal" id="sfVariantModal" aria-hidden="true">
    <div class="sf-variant-modal-box" role="dialog" aria-modal="true" aria-labelledby="sfVariantModalTitle">
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
            <img id="sfModalVariantImg" src="" alt="Variant" style="width:48px;height:48px;border-radius:6px;object-fit:cover;border:1px solid #e2e8f0;display:none;">
            <div>
                <div class="sf-variant-modal-title" id="sfVariantModalTitle" style="margin-bottom:0;">Choose size and colour</div>
                <div class="sf-variant-meta" id="sfModalVariantMeta" style="margin-top:2px;">Select a size and colour.</div>
            </div>
        </div>
        <div class="sf-variant-row" id="sfModalSizeRow" style="display:none;">
            <span class="sf-variant-label">Size</span>
            <div class="sf-variant-chips" id="sfModalSizes"></div>
        </div>
        <div class="sf-variant-row" id="sfModalColourRow" style="display:none;">
            <span class="sf-variant-label">Colour</span>
            <div class="sf-variant-chips" id="sfModalColours"></div>
        </div>
        <div class="sf-variant-modal-actions">
            <button type="button" class="ms-card-add-btn" style="width:auto;padding:0 14px;" onclick="sfCloseVariantModal()">Cancel</button>
            <button type="button" class="ms-card-buy-btn" id="sfModalConfirmBtn" style="width:auto;margin-top:0;padding:0 16px;" onclick="sfConfirmVariantModal()">Continue</button>
        </div>
    </div>
</div>

<script>
(function () {
    function lockBody() {
        document.body.classList.add('ms-cart-lock');
    }
    function unlockIfNoneOpen() {
        var cart = document.getElementById('msCartOverlay');
        var acc = document.getElementById('msAccountOverlay');
        var loc = document.getElementById('msLocationOverlay');
        var cartOpen = cart && cart.classList.contains('is-open');
        var accOpen = acc && acc.classList.contains('is-open');
        var locOpen = loc && loc.classList.contains('is-open');
        if (!cartOpen && !accOpen && !locOpen) {
            document.body.classList.remove('ms-cart-lock');
        }
    }
    function closeDrawer(overlay) {
        if (!overlay) return;
        overlay.classList.remove('is-open');
        overlay.hidden = true;
        overlay.setAttribute('aria-hidden', 'true');
        unlockIfNoneOpen();
    }
    function openDrawer(overlay) {
        if (!overlay) return;
        var overlays = [document.getElementById('msCartOverlay'), document.getElementById('msAccountOverlay'), document.getElementById('msLocationOverlay')];
        overlays.forEach(function (o) {
            if (o && o !== overlay) closeDrawer(o);
        });
        overlay.hidden = false;
        overlay.classList.add('is-open');
        overlay.setAttribute('aria-hidden', 'false');
        lockBody();
    }
    function bindDrawer(overlayId, toggleId, closeId) {
        var overlay = document.getElementById(overlayId);
        var toggle = document.getElementById(toggleId);
        var closeBtn = document.getElementById(closeId);
        if (!overlay) return overlay;
        if (toggle) {
            toggle.addEventListener('click', function (e) {
                e.preventDefault();
                if (overlay.classList.contains('is-open')) closeDrawer(overlay);
                else openDrawer(overlay);
            });
        }
        if (closeBtn) {
            closeBtn.addEventListener('click', function () { closeDrawer(overlay); });
        }
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) closeDrawer(overlay);
        });
        if (overlay.classList.contains('is-open')) {
            overlay.hidden = false;
            lockBody();
        }
        return overlay;
    }

    var cartOverlay = bindDrawer('msCartOverlay', 'msCartToggle', 'msCartClose');
    var accOverlay = bindDrawer('msAccountOverlay', 'msAccountToggle', 'msAccountClose');
    var locOverlay = bindDrawer('msLocationOverlay', 'msLocationToggle', null);

    // Location Drawer View Switching (Prompt vs Form)
    var promptView = document.getElementById('msLocPromptView');
    var formView = document.getElementById('msLocFormView');
    var locHeadBtn = document.getElementById('msLocTopActionBtn');
    var locTitle = document.getElementById('msLocTitle');
    var btnOpenForm = document.getElementById('msBtnOpenAddressForm');

    function showLocPrompt() {
        if (promptView && formView) {
            promptView.style.display = 'flex';
            formView.style.display = 'none';
            if (locTitle) locTitle.textContent = 'Set Delivery Location';
            if (locHeadBtn) {
                locHeadBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>';
                locHeadBtn.setAttribute('aria-label', 'Close');
            }
        }
    }

    function showLocForm() {
        if (promptView && formView) {
            promptView.style.display = 'none';
            formView.style.display = 'block';
            if (locTitle) locTitle.textContent = 'Address Details';
            if (locHeadBtn) {
                locHeadBtn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>';
                locHeadBtn.setAttribute('aria-label', 'Back');
            }
        }
    }

    if (btnOpenForm) {
        btnOpenForm.addEventListener('click', showLocForm);
    }
    if (locHeadBtn) {
        locHeadBtn.addEventListener('click', function () {
            if (formView && formView.style.display !== 'none') {
                showLocPrompt();
            } else {
                closeDrawer(locOverlay);
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (locOverlay && locOverlay.classList.contains('is-open')) closeDrawer(locOverlay);
        else if (accOverlay && accOverlay.classList.contains('is-open')) closeDrawer(accOverlay);
        else if (cartOverlay && cartOverlay.classList.contains('is-open')) closeDrawer(cartOverlay);
    });

    var summaryLink = document.getElementById('msCartSummaryLink');
    var summaryBox = document.getElementById('msCartSummary');
    if (summaryLink && summaryBox) {
        summaryLink.addEventListener('click', function () {
            summaryBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    }

    document.querySelectorAll('[data-acc-close]').forEach(function (link) {
        link.addEventListener('click', function () {
            closeDrawer(accOverlay);
        });
    });

    window.openLocationDrawerFromCheckout = function(returnPage) {
        var rPage = returnPage || 'checkout';
        if (locOverlay) {
            var retInput = locOverlay.querySelector('input[name="return_page"]');
            if (retInput) retInput.value = rPage;
            showLocPrompt();
            openDrawer(locOverlay);
        }
    };

    window.openLocationDrawerDirect = function(returnPage) {
        var rPage = returnPage || 'checkout';
        if (locOverlay) {
            var retInput = locOverlay.querySelector('input[name="return_page"]');
            if (retInput) retInput.value = rPage;
            showLocForm();
            openDrawer(locOverlay);
        }
    };

    window.openLocationDrawerFromCart = function() {
        window.openLocationDrawerFromCheckout('checkout');
    };
})();
</script>
<script>
/* ==========================================================================
   Storefront Banner Smooth Carousel & Auto-Play Engine
   ========================================================================== */
(function () {
    var sfBannerCurrentIdx = 0;
    var sfBannerAutoplayTimer = null;
    var sfBannerIsPaused = false;

    function sfBannerGetCards() {
        var grid = document.getElementById('msBanners');
        return grid ? grid.querySelectorAll('.ms-banner-card') : [];
    }

    function sfBannerUpdateDots(idx) {
        var dots = document.querySelectorAll('.ms-banner-dot');
        for (var i = 0; i < dots.length; i++) {
            dots[i].classList.toggle('is-active', i === idx);
        }
    }

    window.sfBannerGoTo = function(idx) {
        var grid = document.getElementById('msBanners');
        var cards = sfBannerGetCards();
        if (!grid || !cards.length) return;
        idx = Math.max(0, Math.min(idx, cards.length - 1));
        sfBannerCurrentIdx = idx;
        var targetCard = cards[idx];
        if (targetCard) {
            var scrollLeft = targetCard.offsetLeft - grid.offsetLeft;
            grid.scrollTo({
                left: scrollLeft,
                behavior: 'smooth'
            });
        }
        sfBannerUpdateDots(idx);
    };

    window.sfBannerMove = function(dir) {
        var cards = sfBannerGetCards();
        if (!cards.length) return;
        var nextIdx = (sfBannerCurrentIdx + dir + cards.length) % cards.length;
        window.sfBannerGoTo(nextIdx);
    };

    function sfInitBannerCarousel() {
        var wrap = document.getElementById('msBannersWrapper');
        var grid = document.getElementById('msBanners');
        if (!wrap || !grid) return;

        // Pause on hover
        wrap.addEventListener('mouseenter', function() { sfBannerIsPaused = true; });
        wrap.addEventListener('mouseleave', function() { sfBannerIsPaused = false; });
        wrap.addEventListener('touchstart', function() { sfBannerIsPaused = true; }, { passive: true });
        wrap.addEventListener('touchend', function() {
            setTimeout(function() { sfBannerIsPaused = false; }, 5000);
        }, { passive: true });

        // Sync dots on scroll
        var scrollTimeout;
        grid.addEventListener('scroll', function() {
            clearTimeout(scrollTimeout);
            scrollTimeout = setTimeout(function() {
                var cards = sfBannerGetCards();
                if (!cards.length) return;
                var scrollLeft = grid.scrollLeft;
                var closestIdx = 0;
                var minDiff = Infinity;
                for (var i = 0; i < cards.length; i++) {
                    var diff = Math.abs(cards[i].offsetLeft - grid.offsetLeft - scrollLeft);
                    if (diff < minDiff) {
                        minDiff = diff;
                        closestIdx = i;
                    }
                }
                sfBannerCurrentIdx = closestIdx;
                sfBannerUpdateDots(closestIdx);
            }, 60);
        }, { passive: true });

        // Auto-play interval
        clearInterval(sfBannerAutoplayTimer);
        sfBannerAutoplayTimer = setInterval(function() {
            if (sfBannerIsPaused) return;
            var cards = sfBannerGetCards();
            if (!cards || cards.length <= 1) return;
            var nextIdx = (sfBannerCurrentIdx + 1) % cards.length;
            window.sfBannerGoTo(nextIdx);
        }, 3500);
    }

    document.addEventListener('visibilitychange', function () {
        sfBannerIsPaused = document.hidden;
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', sfInitBannerCarousel);
    } else {
        sfInitBannerCarousel();
    }
})();

// Animated search placeholder slot-machine / slide effect
(function () {
    var searchWrap = document.querySelector('.ms-search-wrap');
    var searchInput = document.getElementById('msSearchInput');
    var wordEl = document.getElementById('msSearchWord');
    if (!searchInput || !wordEl || !searchWrap) return;

    var categories = <?= json_encode(array_values($searchCategories), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    if (!Array.isArray(categories) || categories.length === 0) return;

    var catIndex = 0;
    var timer = null;
    var isFocused = false;

    function checkValue() {
        if (searchInput.value && searchInput.value.trim() !== '') {
            searchWrap.classList.add('has-val');
        } else {
            searchWrap.classList.remove('has-val');
        }
    }

    function switchWord() {
        if (isFocused || (searchInput.value && searchInput.value.trim() !== '')) {
            return;
        }

        // 1. Slide OUT current word
        wordEl.classList.remove('ms-slide-in');
        wordEl.classList.add('ms-slide-out');

        setTimeout(function () {
            // 2. Change text to next category
            catIndex = (catIndex + 1) % categories.length;
            wordEl.textContent = '"' + categories[catIndex] + '"';

            // 3. Slide IN next word
            wordEl.classList.remove('ms-slide-out');
            wordEl.classList.add('ms-slide-in');

            // Schedule next switch in 1.7 seconds
            timer = setTimeout(switchWord, 1700);
        }, 260);
    }

    searchInput.addEventListener('focus', function () {
        isFocused = true;
        searchWrap.classList.add('is-active');
        if (timer) clearTimeout(timer);
    });

    searchInput.addEventListener('blur', function () {
        isFocused = false;
        searchWrap.classList.remove('is-active');
        checkValue();
        if (!searchInput.value || searchInput.value.trim() === '') {
            timer = setTimeout(switchWord, 1400);
        }
    });

    searchInput.addEventListener('input', checkValue);

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            if (timer) clearTimeout(timer);
        } else if (!isFocused && (!searchInput.value || searchInput.value.trim() === '')) {
            switchWord();
        }
    });

    checkValue();
    timer = setTimeout(switchWord, 1700);
})();

function sfCardSlide(btn, dir) {
    var wrap = btn.closest('.ms-product-img-wrap');
    if (!wrap) return;
    var slides = wrap.querySelectorAll('.ms-card-img-track .ms-card-media-slide');
    if (!slides || slides.length === 0) {
        slides = wrap.querySelectorAll('.ms-card-img-track img');
    }
    var dots = wrap.querySelectorAll('.ms-card-dots .ms-card-dot');
    if (!slides || slides.length <= 1) return;
    
    var currentIdx = 0;
    for (var i = 0; i < slides.length; i++) {
        if (slides[i].style.display !== 'none' && !slides[i].hidden) {
            currentIdx = i;
            break;
        }
    }
    
    var nextIdx = (currentIdx + dir + slides.length) % slides.length;
    
    for (var j = 0; j < slides.length; j++) {
        var isVid = slides[j].querySelector('video') || slides[j].tagName === 'VIDEO';
        slides[j].style.display = (j === nextIdx) ? (isVid ? 'flex' : 'block') : 'none';
        slides[j].classList.toggle('is-active', j === nextIdx);
        var vidEl = slides[j].querySelector('video');
        if (vidEl) {
            if (j === nextIdx) {
                vidEl.play().catch(function(){});
            } else {
                vidEl.pause();
            }
        }
    }
    for (var k = 0; k < dots.length; k++) {
        dots[k].classList.toggle('is-active', k === nextIdx);
    }
}

var pdpMedia = <?= !empty($pdpMedia ?? null) ? json_encode($pdpMedia) : '[]' ?>;
var pdpCurrentIdx = 0;

function sfPdpSlide(dir) {
    if (!pdpMedia || pdpMedia.length <= 1) return;
    pdpCurrentIdx = (pdpCurrentIdx + dir + pdpMedia.length) % pdpMedia.length;
    sfPdpSetMedia(pdpCurrentIdx);
}

function sfPdpSetMedia(idx) {
    if (!pdpMedia || !pdpMedia[idx]) return;
    pdpCurrentIdx = idx;
    var item = pdpMedia[idx];
    var mainImg = document.getElementById('pdpMainImg');
    var mainVid = document.getElementById('pdpMainVideo');

    if (item.is_video || item.type === 'video') {
        if (mainImg) mainImg.style.display = 'none';
        if (mainVid) {
            mainVid.style.display = 'block';
            if (mainVid.src !== item.url) {
                mainVid.src = item.url;
            }
            mainVid.play().catch(function(){});
        }
    } else {
        if (mainVid) {
            mainVid.pause();
            mainVid.style.display = 'none';
        }
        if (mainImg) {
            mainImg.style.display = 'block';
            mainImg.src = item.url;
        }
    }

    var thumbs = document.querySelectorAll('.ms-pdp-thumb');
    for (var i = 0; i < thumbs.length; i++) {
        thumbs[i].classList.toggle('is-active', i === idx);
    }
}

function sfPdpSetImage(idx) {
    sfPdpSetMedia(idx);
}

var sfPendingVariantForm = null;
var sfPendingVariantCallback = null;
var sfPendingVariantList = [];

function sfGetFormVariants(form) {
    if (!form) return [];
    var raw = form.getAttribute('data-variants');
    if (!raw) return [];
    try { return JSON.parse(raw) || []; } catch (e) { return []; }
}

function sfFormNeedsVariantPick(form) {
    var list = sfGetFormVariants(form);
    if (!list.length) return false;
    var inp = form.querySelector('[name="variant_id"]');
    var vid = inp ? parseInt(inp.value || '0', 10) : 0;
    return !vid;
}

function sfUniqueVariantValues(list, key) {
    var out = [];
    list.forEach(function (row) {
        var val = String(row[key] || '').trim();
        if (val && out.indexOf(val) === -1) out.push(val);
    });
    return out;
}

function sfFindVariantMatch(list, size, colour) {
    var sizes = sfUniqueVariantValues(list, 'size');
    var rawColours = sfUniqueVariantValues(list, 'colour');
    var colours = rawColours.filter(function(c){
        return c && c.toLowerCase() !== 'default' && c.toLowerCase() !== 'standard';
    });
    if (sizes.length && !size) return null;
    if (colours.length && !colour) return null;
    return list.find(function (row) {
        var sizeOk = !sizes.length || (row.size && String(row.size).trim().toLowerCase() === String(size).trim().toLowerCase());
        var rowCol = String(row.colour || '').trim().toLowerCase();
        var matchCol = String(colour || '').trim().toLowerCase();
        var colourOk = !colours.length || (matchCol !== '' && rowCol === matchCol) || (!matchCol && (!row.colour || rowCol === 'default' || rowCol === 'standard'));
        return sizeOk && colourOk;
    }) || null;
}

function sfPaintVariantChips(container, values, attrName) {
    if (!container) return;
    container.innerHTML = '';
    values.forEach(function (value) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sf-variant-chip';
        btn.setAttribute(attrName, value);
        btn.textContent = value;
        container.appendChild(btn);
    });
}

function sfRefreshVariantModal() {
    var sizes = sfUniqueVariantValues(sfPendingVariantList, 'size');
    var colours = sfUniqueVariantValues(sfPendingVariantList, 'colour');
    var sizeChip = document.querySelector('#sfModalSizes .sf-variant-chip.on');
    var colourChip = document.querySelector('#sfModalColours .sf-variant-chip.on');
    var selectedSize = sizeChip ? sizeChip.getAttribute('data-size') : '';
    var selectedColour = colourChip ? colourChip.getAttribute('data-colour') : '';
    document.querySelectorAll('#sfModalSizes .sf-variant-chip').forEach(function (chip) {
        var size = chip.getAttribute('data-size');
        var ok = sfPendingVariantList.some(function (row) { return row.size === size && row.stock > 0; });
        chip.disabled = !ok;
        chip.classList.toggle('off', !ok);
        if (!ok) chip.classList.remove('on');
    });
    document.querySelectorAll('#sfModalColours .sf-variant-chip').forEach(function (chip) {
        var colour = chip.getAttribute('data-colour');
        var ok = sfPendingVariantList.some(function (row) {
            return (!sizes.length || row.size === selectedSize) && row.colour === colour && row.stock > 0;
        });
        chip.disabled = !ok;
        chip.classList.toggle('off', !ok);
        if (!ok) chip.classList.remove('on');
    });
    var chosen = sfFindVariantMatch(sfPendingVariantList, selectedSize, selectedColour);
    var meta = document.getElementById('sfModalVariantMeta');
    var confirmBtn = document.getElementById('sfModalConfirmBtn');
    var modalImg = document.getElementById('sfModalVariantImg');

    if (modalImg) {
        if (chosen && chosen.image && chosen.image.trim() !== '') {
            modalImg.src = chosen.image;
            modalImg.style.display = 'block';
        } else {
            modalImg.style.display = 'none';
        }
    }

    if (!chosen) {
        if (meta) meta.textContent = 'Select a size and colour.';
        if (confirmBtn) confirmBtn.disabled = true;
        return null;
    }
    if (meta) meta.textContent = '₹' + (parseFloat(chosen.price) || 0).toFixed(2) + ' · ' + chosen.stock + ' in stock';
    if (confirmBtn) confirmBtn.disabled = chosen.stock <= 0;
    return chosen;
}

function sfOpenVariantModal(form, onDone) {
    sfPendingVariantForm = form;
    sfPendingVariantCallback = onDone;
    sfPendingVariantList = sfGetFormVariants(form);
    var sizes = sfUniqueVariantValues(sfPendingVariantList, 'size');
    var colours = sfUniqueVariantValues(sfPendingVariantList, 'colour');
    document.getElementById('sfModalSizeRow').style.display = sizes.length ? 'block' : 'none';
    document.getElementById('sfModalColourRow').style.display = colours.length ? 'block' : 'none';
    sfPaintVariantChips(document.getElementById('sfModalSizes'), sizes, 'data-size');
    sfPaintVariantChips(document.getElementById('sfModalColours'), colours, 'data-colour');
    var first = sfPendingVariantList.find(function (row) { return row.stock > 0; });
    if (first && first.size) {
        var sc = document.querySelector('#sfModalSizes [data-size="' + CSS.escape(first.size) + '"]');
        if (sc) sc.classList.add('on');
    }
    sfRefreshVariantModal();
    if (first && first.colour) {
        var cc = document.querySelector('#sfModalColours [data-colour="' + CSS.escape(first.colour) + '"]');
        if (cc && !cc.disabled) cc.classList.add('on');
    }
    sfRefreshVariantModal();
    document.getElementById('sfVariantModal').classList.add('open');
}

function sfCloseVariantModal() {
    var modal = document.getElementById('sfVariantModal');
    if (modal) modal.classList.remove('open');
    sfPendingVariantForm = null;
    sfPendingVariantCallback = null;
    sfPendingVariantList = [];
}

function sfConfirmVariantModal() {
    var chosen = sfRefreshVariantModal();
    if (!sfPendingVariantForm || !chosen) {
        alert('Choose a size and colour before continuing.');
        return;
    }
    var inp = sfPendingVariantForm.querySelector('[name="variant_id"]');
    if (inp) inp.value = String(chosen.id);
    var cb = sfPendingVariantCallback;
    var form = sfPendingVariantForm;
    sfCloseVariantModal();
    if (typeof cb === 'function') cb(form);
}

['sfModalSizes', 'sfModalColours'].forEach(function (id) {
    var box = document.getElementById(id);
    if (!box) return;
    box.addEventListener('click', function (e) {
        var chip = e.target.closest('.sf-variant-chip');
        if (!chip || chip.disabled) return;
        box.querySelectorAll('.sf-variant-chip').forEach(function (el) { el.classList.remove('on'); });
        chip.classList.add('on');
        sfRefreshVariantModal();
    });
});

function sfInitStorePdpVariants(variantList, parentProductInfo) {
    if (!variantList || !variantList.length) return;
    var sizesBox = document.getElementById('sfPdpSizes');
    var coloursBox = document.getElementById('sfPdpColours');
    var form = document.querySelector('.sf-store-cart-form[data-variants]');
    if (!sizesBox || !coloursBox || !form) return;

    var parentImgEl = document.getElementById('pdpMainImg');
    var parentDefaultImg = parentImgEl ? (parentImgEl.getAttribute('src') || '') : '';
    var parentDefaultPrice = parentProductInfo && parentProductInfo.price ? parentProductInfo.price : '';
    var parentDefaultStock = parentProductInfo && parentProductInfo.stock !== undefined ? parentProductInfo.stock : 0;

    var sizes = sfUniqueVariantValues(variantList, 'size');
    var rawColours = sfUniqueVariantValues(variantList, 'colour');
    var colours = rawColours.filter(function(c){
        return c && c.toLowerCase() !== 'default' && c.toLowerCase() !== 'standard';
    });

    document.getElementById('sfPdpSizeRow').style.display = sizes.length ? 'block' : 'none';
    document.getElementById('sfPdpColourRow').style.display = colours.length ? 'block' : 'none';
    sfPaintVariantChips(sizesBox, sizes, 'data-size');
    sfPaintVariantChips(coloursBox, colours, 'data-colour');

    function refreshPdpVariant(isUserClick) {
        var sizeChip = sizesBox ? sizesBox.querySelector('.sf-variant-chip.on') : null;
        var colourChip = coloursBox ? coloursBox.querySelector('.sf-variant-chip.on') : null;
        var selectedSize = sizeChip ? sizeChip.getAttribute('data-size') : '';
        var selectedColour = colourChip ? colourChip.getAttribute('data-colour') : '';
        var meta = document.getElementById('sfPdpVariantMeta');
        var vidInput = document.getElementById('sfPdpVariantId');
        var qtyInput = document.getElementById('pdpQty');
        var priceEl = document.querySelector('.ms-pdp-price');
        var mainImg = document.getElementById('pdpMainImg');
        var mainVid = document.getElementById('pdpMainVideo');

        var totalStock = 0;
        variantList.forEach(function(r){ totalStock += (parseInt(r.stock, 10) || 0); });
        if (totalStock === 0 && parentDefaultStock > 0) totalStock = parentDefaultStock;

        // If sizes exist and none chosen yet
        if (sizes.length > 0 && !selectedSize) {
            if (vidInput) vidInput.value = '';
            if (meta) meta.textContent = totalStock > 0 ? (totalStock + ' in stock · Please select a size') : 'Out of stock';
            if (priceEl && parentDefaultPrice) {
                priceEl.textContent = '₹' + parseFloat(parentDefaultPrice).toFixed(2);
            }
            if (qtyInput) {
                qtyInput.setAttribute('max', String(Math.max(1, totalStock || 1)));
                if (totalStock <= 0) qtyInput.setAttribute('disabled', 'disabled');
                else qtyInput.removeAttribute('disabled');
            }
            return;
        }

        // If colours exist and none chosen yet
        if (colours.length > 0 && !selectedColour) {
            if (vidInput) vidInput.value = '';
            if (meta) meta.textContent = totalStock > 0 ? (totalStock + ' in stock · Please select a colour') : 'Out of stock';
            return;
        }

        var chosen = sfFindVariantMatch(variantList, selectedSize, selectedColour);
        if (!chosen) {
            if (meta) meta.textContent = 'Select a size and colour.';
            if (vidInput) vidInput.value = '';
            return;
        }
        if (vidInput) vidInput.value = String(chosen.id);
        if (meta) meta.textContent = (chosen.stock > 0 ? (chosen.stock + ' in stock') : 'Out of stock for this size and colour');
        if (priceEl && parseFloat(chosen.price) > 0) {
            priceEl.textContent = '₹' + parseFloat(chosen.price).toFixed(2);
        }
        if (qtyInput) {
            qtyInput.setAttribute('max', String(Math.max(1, chosen.stock || 1)));
            if (chosen.stock <= 0) qtyInput.setAttribute('disabled', 'disabled');
            else qtyInput.removeAttribute('disabled');
        }

        // Switch main image to chosen variant image on click
        if (isUserClick) {
            if (chosen.image && chosen.image.trim() !== '') {
                if (mainVid) {
                    mainVid.pause();
                    mainVid.style.display = 'none';
                }
                if (mainImg) {
                    mainImg.style.display = 'block';
                    mainImg.src = chosen.image;
                }
                if (typeof pdpMedia !== 'undefined' && pdpMedia && pdpMedia.length) {
                    var foundIdx = -1;
                    for (var mi = 0; mi < pdpMedia.length; mi++) {
                        if (pdpMedia[mi].url === chosen.image || (pdpMedia[mi].variant_id && pdpMedia[mi].variant_id === chosen.id)) {
                            foundIdx = mi;
                            break;
                        }
                    }
                    if (foundIdx >= 0) {
                        pdpCurrentIdx = foundIdx;
                        var thumbs = document.querySelectorAll('.ms-pdp-thumb');
                        for (var ti = 0; ti < thumbs.length; ti++) {
                            thumbs[ti].classList.toggle('is-active', ti === foundIdx);
                        }
                    }
                }
            } else if (parentDefaultImg && parentDefaultImg.trim() !== '') {
                if (mainVid) {
                    mainVid.pause();
                    mainVid.style.display = 'none';
                }
                if (mainImg) {
                    mainImg.style.display = 'block';
                    mainImg.src = parentDefaultImg;
                }
                if (typeof pdpMedia !== 'undefined' && pdpMedia && pdpMedia.length) {
                    pdpCurrentIdx = 0;
                    var thumbs = document.querySelectorAll('.ms-pdp-thumb');
                    for (var ti = 0; ti < thumbs.length; ti++) {
                        thumbs[ti].classList.toggle('is-active', ti === 0);
                    }
                }
            }
        }
    }

    [sizesBox, coloursBox].forEach(function (box) {
        if (!box) return;
        box.addEventListener('click', function (e) {
            var chip = e.target.closest('.sf-variant-chip');
            if (!chip) return;
            box.querySelectorAll('.sf-variant-chip').forEach(function (el) { el.classList.remove('on'); });
            chip.classList.add('on');
            refreshPdpVariant(true);
        });
    });

    // If only one colour exists, auto-select it
    if (colours.length === 1) {
        var onlyColChip = coloursBox.querySelector('.sf-variant-chip');
        if (onlyColChip) onlyColChip.classList.add('on');
    }
    refreshPdpVariant(false);
}

function handleAjaxAddToCart(ev, form, isBuyNow) {
    if (isBuyNow) {
        handleBuyNow(ev, form);
        return;
    }
    if (ev) ev.preventDefault();
    if (sfFormNeedsVariantPick(form)) {
        sfOpenVariantModal(form, function (readyForm) { handleAjaxAddToCart(null, readyForm, false); });
        return;
    }
    var btn = form.querySelector('.ms-card-add-btn, .ms-pdp-add-btn');
    if (!btn) btn = form.querySelector('button[type="submit"]');
    var origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="animation:spin 0.8s linear infinite"><circle cx="12" cy="12" r="10" stroke-dasharray="32" stroke-dashoffset="12"/></svg> <span>Adding...</span>';
    }

    var formData = new FormData(form);
    formData.append('ajax', '1');

    fetch(form.action || window.location.href, {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data && data.success) {
            var badges = document.querySelectorAll('#msCartBadge, .ms-cart-badge, .ms-bottom-cart-badge');
            badges.forEach(function(b) {
                b.textContent = data.cart_count;
                b.style.display = data.cart_count > 0 ? '' : 'none';
            });
            var prevBg = btn ? btn.style.background : '';
            if (btn) {
                btn.disabled = false;
                btn.style.background = '#16a34a';
                btn.classList.add('is-success-pop');
                btn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg> <span>Added!</span>';
                setTimeout(function() {
                    btn.disabled = false;
                    btn.style.background = prevBg;
                    btn.classList.remove('is-success-pop');
                    btn.innerHTML = origHtml;
                }, 1400);
            }
        } else {
            alert((data && data.message) ? data.message : 'Could not add item to cart.');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        }
    })
    .catch(function(err) {
        form.submit();
    });
}

function handleBuyNow(ev, form) {
    if (ev) ev.preventDefault();
    if (sfFormNeedsVariantPick(form)) {
        sfOpenVariantModal(form, function (readyForm) { handleBuyNow(null, readyForm); });
        return;
    }
    var btn = form.querySelector('.ms-card-buy-btn, .ms-pdp-buy-btn');
    if (!btn) btn = form.querySelector('button[type="button"]');
    var origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="animation:spin 0.8s linear infinite"><circle cx="12" cy="12" r="10" stroke-dasharray="32" stroke-dashoffset="12"/></svg> <span>Proceeding...</span>';
    }

    var formData = new FormData(form);
    formData.set('action', 'buy_now');
    formData.append('ajax', '1');

    fetch(form.action || window.location.href, {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data && data.success && data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        alert((data && data.message) ? data.message : 'Could not start checkout.');
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    })
    .catch(function() {
        var act = form.querySelector('input[name="action"]');
        if (act) act.value = 'buy_now';
        form.submit();
    });
}

function closeBuyNowSummary() {
    var overlay = document.getElementById('msCartOverlay');
    if (overlay) {
        overlay.classList.remove('is-open');
        overlay.hidden = true;
        overlay.setAttribute('aria-hidden', 'true');
    }
    document.body.classList.remove('ms-cart-lock');
    goToCartMainView();
}

function selectDrawerPaymentMethod(methodKey, methodTitle, labelEl) {
    var hiddenInput = document.getElementById('msDrawerSelectedPaymentMethod');
    if (hiddenInput) hiddenInput.value = methodKey;

    var titleEl = document.getElementById('msDrawerPayTitle');
    if (titleEl) titleEl.textContent = methodTitle;

    var options = document.querySelectorAll('.ms-cd-pm-option');
    options.forEach(function(opt) { opt.classList.remove('is-selected'); });

    if (labelEl) {
        labelEl.classList.add('is-selected');
        var r = labelEl.querySelector('input[type="radio"]');
        if (r) r.checked = true;
    }
}

function scrollToPaymentSection() {
    var pmSec = document.getElementById('msDrawerPmSection');
    if (pmSec) {
        pmSec.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function goToCartOrderSummary() {
    var hasLocation = <?= (!empty($hasDeliveryLoc)) ? 'true' : 'false' ?>;
    if (!hasLocation) {
        window.openLocationDrawerFromCheckout('cart');
        return;
    }
    var vMain = document.getElementById('msCartViewMain');
    var vSummary = document.getElementById('msCartViewOrderSummary');
    if (vMain && vSummary) {
        vMain.style.display = 'none';
        vSummary.style.display = 'flex';
    }
}

function goToCartMainView() {
    var vMain = document.getElementById('msCartViewMain');
    var vSummary = document.getElementById('msCartViewOrderSummary');
    if (vMain && vSummary) {
        vSummary.style.display = 'none';
        vMain.style.display = 'flex';
    }
}

var msCheckoutFormPending = null;
var msStoreCheckout = {
    razorpayActive: <?= !empty($storeRazorpayActive) ? 'true' : 'false' ?>,
    orderAmount: <?= json_encode((float) ($osTotal ?? ($drawerCart['total'] ?? 0))) ?>,
    csrfToken: <?= json_encode(csrf_token()) ?>,
    postUrl: <?= json_encode(isset($drawerCheckoutActionUrl) ? $drawerCheckoutActionUrl : public_store_url($storeBiz ?? null, $page ?? 'home', $_GET ?? [])) ?>,
    currency: <?= json_encode($currency ?? '₹') ?>,
    checkoutBuyNow: <?= !empty($osBuyNow) ? 'true' : 'false' ?>,
    customerLoggedIn: <?= !empty($storeCustomerLoggedIn) ? 'true' : 'false' ?>,
    signinUrl: <?= json_encode($drawerSigninUrl ?? ($storeCheckoutSigninUrl ?? '')) ?>,
    signupUrl: <?= json_encode($drawerSignupUrl ?? ($storeCheckoutSignupUrl ?? '')) ?>,
    guestMode: false,
    paymentMethods: <?= json_encode($storePaymentMethods) ?>
};

function storeCheckoutGuestField(scope) {
    if (scope === 'page') return document.getElementById('msPageCheckoutAsGuest');
    return document.getElementById('msDrawerCheckoutAsGuest');
}

function isGuestCheckoutForm(form) {
    if (!form) return false;
    var h = form.querySelector('[name="checkout_as_guest"]');
    if (h && String(h.value) === '1') return true;
    var phoneInput = form.querySelector('[name="phone"]');
    if (phoneInput && phoneInput.value.replace(/\D/g, '').length >= 10) {
        if (h) h.value = '1';
        return true;
    }
    return false;
}

function checkoutFormScope(form) {
    if (!form) return 'drawer';
    return form.id === 'msCheckoutForm' ? 'page' : 'drawer';
}

function storeCheckoutPhoneForScope(scope) {
    var embedded = <?= json_encode($locPhone ?? '') ?>;
    if (embedded && String(embedded).trim() !== '') {
        return String(embedded).trim();
    }
    var form = scope === 'page' ? document.getElementById('msCheckoutForm') : document.getElementById('msDrawerCheckoutForm');
    var ph = form ? form.querySelector('[name="phone"]') : null;
    return ph ? String(ph.value || '').trim() : '';
}

function enableStoreGuestCheckout(scope) {
    var phone = storeCheckoutPhoneForScope(scope);
    if (!phone) {
        alert('Please add your delivery address with mobile number first, then continue as guest.');
        closeCheckoutAuthModal(false);
        if (scope === 'drawer' || scope === 'page') {
            openLocationDrawerFromCheckout(scope === 'drawer' && msStoreCheckout.checkoutBuyNow ? 'buynow' : 'cart');
        }
        return false;
    }
    msStoreCheckout.guestMode = true;
    var hid = storeCheckoutGuestField(scope);
    if (hid) hid.value = '1';
    return true;
}

function navigateCheckoutAuthUrl(url) {
    if (!url || String(url).trim() === '' || String(url).trim() === '#') {
        return;
    }
    window.location.assign(url);
}

function openCheckoutAuthModal() {
    var modal = document.getElementById('msCheckoutAuthModal');
    if (!modal) return;
    var signinBtn = document.getElementById('msCheckoutAuthSigninBtn');
    var signupBtn = document.getElementById('msCheckoutAuthSignupBtn');
    var signinUrl = msStoreCheckout.signinUrl || (signinBtn ? signinBtn.getAttribute('href') : '');
    var signupUrl = msStoreCheckout.signupUrl || (signupBtn ? signupBtn.getAttribute('href') : '');
    if (signinBtn && signinUrl) {
        signinBtn.setAttribute('href', signinUrl);
        signinBtn.onclick = function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            navigateCheckoutAuthUrl(signinUrl);
        };
    }
    if (signupBtn && signupUrl) {
        signupBtn.setAttribute('href', signupUrl);
        signupBtn.onclick = function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            navigateCheckoutAuthUrl(signupUrl);
        };
    }
    modal.classList.add('is-open');
    modal.hidden = false;
    modal.removeAttribute('hidden');
    modal.style.display = 'flex';
    modal.setAttribute('aria-hidden', 'false');
}

function closeCheckoutAuthModal(clearPending) {
    var modal = document.getElementById('msCheckoutAuthModal');
    if (modal) {
        modal.classList.remove('is-open');
        modal.hidden = true;
        modal.setAttribute('hidden', '');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
    if (clearPending) {
        msCheckoutFormPending = null;
    }
}

function continueGuestCheckoutFromAuthModal() {
    var form = msCheckoutFormPending;
    if (!form) return;
    var scope = checkoutFormScope(form);
    if (!enableStoreGuestCheckout(scope)) {
        return;
    }
    closeCheckoutAuthModal(false);
    openConfirmOrderModal();
}

function sfFormatMoney(amount) {
    var sym = msStoreCheckout.currency || '₹';
    return sym + Number(amount || 0).toFixed(2);
}

function sfApplyStoreTotalsToUi(totals) {
    if (!totals) return;
    var sub = document.getElementById('msOsSubtotalText');
    var tax = document.getElementById('msOsTaxText');
    var total = document.getElementById('msOsTotalText');
    if (sub) sub.textContent = sfFormatMoney(totals.subtotal);
    if (tax) tax.textContent = sfFormatMoney(totals.tax);
    if (total) total.textContent = sfFormatMoney(totals.total);
    msStoreCheckout.orderAmount = Number(totals.total) || 0;

    var delText = document.getElementById('msOsDeliveryText');
    if (delText) {
        var dCharge = Number(totals.delivery_charge || 0);
        delText.textContent = dCharge > 0 ? ('+ ' + sfFormatMoney(dCharge)) : 'Free';
        delText.className = dCharge > 0 ? 'ms-cd-delivery' : 'ms-cd-free';
    }
    var cdDelText = document.getElementById('msCdDeliveryText');
    if (cdDelText) {
        var cdDCharge = Number(totals.delivery_charge || 0);
        cdDelText.textContent = cdDCharge > 0 ? ('+ ' + sfFormatMoney(cdDCharge)) : 'Free';
        cdDelText.className = cdDCharge > 0 ? 'ms-cd-delivery' : 'ms-cd-free';
    }

    var promoRow = document.getElementById('msOsPromoRow');
    var promoText = document.getElementById('msOsPromoText');
    if (promoRow && promoText) {
        if (totals.promo_discount > 0) {
            promoRow.style.display = '';
            promoText.textContent = '− ' + sfFormatMoney(totals.promo_discount);
        } else {
            promoRow.style.display = 'none';
        }
    }
    var couponRow = document.getElementById('msOsCouponRow');
    var couponText = document.getElementById('msOsCouponText');
    if (couponRow && couponText) {
        if (totals.coupon_discount > 0) {
            couponRow.style.display = '';
            couponText.textContent = '− ' + sfFormatMoney(totals.coupon_discount);
        } else {
            couponRow.style.display = 'none';
        }
    }
    var hidId = document.getElementById('msDrawerCouponId');
    var hidCode = document.getElementById('msDrawerCouponCode');
    if (hidId) hidId.value = totals.applied_coupon_id ? String(totals.applied_coupon_id) : '';
    if (hidCode) hidCode.value = totals.applied_coupon_code || '';

    var saveBadge = document.getElementById('msOsCheckoutSaveBadge');
    var saveAmt = document.getElementById('msOsCheckoutSaveAmount');
    var checkoutSave = (Number(totals.promo_discount) || 0) + (Number(totals.coupon_discount) || 0);
    if (saveBadge && saveAmt) {
        if (checkoutSave > 0) {
            saveBadge.style.display = '';
            saveAmt.textContent = sfFormatMoney(checkoutSave);
        } else {
            saveBadge.style.display = 'none';
        }
    }
}

function applyStoreCouponCode() {
    var input = document.getElementById('msStoreCouponCode');
    var err = document.getElementById('msStoreCouponError');
    var code = input ? input.value.trim() : '';
    if (!code) {
        if (err) { err.style.display = 'block'; err.textContent = 'Enter a coupon code.'; }
        return;
    }
    var fd = new FormData();
    fd.append('action', 'validate_store_coupon');
    fd.append('csrf_token', msStoreCheckout.csrfToken);
    fd.append('coupon_code', code);
    if (msStoreCheckout.checkoutBuyNow) fd.append('checkout_mode', 'buynow');
    var btn = document.getElementById('msStoreCouponApplyBtn');
    if (btn) btn.disabled = true;
    fetch(msStoreCheckout.postUrl, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (btn) btn.disabled = false;
            if (!data.valid) {
                if (err) { err.style.display = 'block'; err.textContent = data.error || 'Invalid coupon.'; }
                return;
            }
            if (err) err.style.display = 'none';
            sfApplyStoreTotalsToUi(data.totals);
            var applied = document.getElementById('msStoreCouponApplied');
            var appliedCode = document.getElementById('msStoreCouponAppliedCode');
            if (applied && appliedCode && data.code) {
                applied.style.display = '';
                appliedCode.textContent = data.code;
            }
        })
        .catch(function () {
            if (btn) btn.disabled = false;
            if (err) { err.style.display = 'block'; err.textContent = 'Could not apply coupon. Try again.'; }
        });
}

function removeStoreCouponCode() {
    var fd = new FormData();
    fd.append('action', 'remove_store_coupon');
    fd.append('csrf_token', msStoreCheckout.csrfToken);
    if (msStoreCheckout.checkoutBuyNow) fd.append('checkout_mode', 'buynow');
    fetch(msStoreCheckout.postUrl, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            sfApplyStoreTotalsToUi(data.totals);
            var input = document.getElementById('msStoreCouponCode');
            if (input) input.value = '';
            var applied = document.getElementById('msStoreCouponApplied');
            if (applied) applied.style.display = 'none';
            var err = document.getElementById('msStoreCouponError');
            if (err) err.style.display = 'none';
        });
}

function storefrontPaymentNeedsRazorpay(method) {
    if (!msStoreCheckout.razorpayActive) return false;
    var pm = msStoreCheckout.paymentMethods && msStoreCheckout.paymentMethods[method];
    if (pm && typeof pm.online !== 'undefined') {
        return !!pm.online;
    }
    return ['upi', 'card', 'netbanking', 'razorpay'].indexOf(method) >= 0;
}

function storefrontRzpFieldIds(form) {
    if (form && form.id === 'msCheckoutForm') {
        return { order: 'msCheckoutRzpOrderId', payment: 'msCheckoutRzpPaymentId', signature: 'msCheckoutRzpSignature' };
    }
    return { order: 'msDrawerRzpOrderId', payment: 'msDrawerRzpPaymentId', signature: 'msDrawerRzpSignature' };
}

function storefrontRzpMethodConfig(methodKey) {
    if (methodKey === 'upi') return { upi: true, card: false, netbanking: false, wallet: false };
    if (methodKey === 'card') return { upi: false, card: true, netbanking: false, wallet: false };
    if (methodKey === 'netbanking') return { upi: false, card: false, netbanking: true, wallet: false };
    return { upi: true, card: true, netbanking: true, wallet: true };
}

function startStoreRazorpayCheckout(methodKey) {
    if (!msCheckoutFormPending || !msStoreCheckout.razorpayActive) {
        return;
    }
    var btn = document.getElementById('msConfirmProceedBtn');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Opening payment...';
    }
    var amount = msStoreCheckout.orderAmount;
    if (!amount || amount < 1) {
        alert('Order total must be at least ₹1 to pay online.');
        if (btn) { btn.disabled = false; btn.textContent = 'Confirm & Place Order'; }
        return;
    }
    var rzpForm = new FormData();
    rzpForm.append('csrf_token', msStoreCheckout.csrfToken);
    rzpForm.append('action', 'create_razorpay_order');
    rzpForm.append('amount', String(Number(amount).toFixed(2)));
    fetch(msStoreCheckout.postUrl, { method: 'POST', body: rzpForm })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Confirm & Place Order';
            }
            if (!data.success) {
                alert(data.error || 'Could not start Razorpay checkout.');
                return;
            }
            if (typeof Razorpay === 'undefined') {
                alert('Payment gateway failed to load. Please refresh and try again.');
                return;
            }
            var fieldIds = storefrontRzpFieldIds(msCheckoutFormPending);
            var prefill = {};
            var phoneInput = msCheckoutFormPending.querySelector('input[name="phone"]');
            var emailInput = msCheckoutFormPending.querySelector('input[name="email"]');
            var nameInput = msCheckoutFormPending.querySelector('input[name="name"]');
            if (nameInput && nameInput.value) prefill.name = nameInput.value;
            if (emailInput && emailInput.value) prefill.email = emailInput.value;
            if (phoneInput && phoneInput.value) prefill.contact = phoneInput.value.replace(/\D/g, '').slice(-10);
            var rzp = new Razorpay({
                key: data.key,
                amount: data.amount,
                currency: data.currency || 'INR',
                name: data.name || 'Online Store',
                description: 'Store order payment',
                order_id: data.order_id,
                prefill: prefill,
                method: storefrontRzpMethodConfig(methodKey),
                handler: function (resp) {
                    var o = document.getElementById(fieldIds.order);
                    var p = document.getElementById(fieldIds.payment);
                    var s = document.getElementById(fieldIds.signature);
                    if (o) o.value = resp.razorpay_order_id || data.order_id;
                    if (p) p.value = resp.razorpay_payment_id || '';
                    if (s) s.value = resp.razorpay_signature || '';
                    msCheckoutFormPending.dataset.confirmed = '1';
                    if (btn) {
                        btn.disabled = true;
                        btn.textContent = 'Placing order...';
                    }
                    msCheckoutFormPending.submit();
                },
                modal: {
                    ondismiss: function () {
                        if (btn) {
                            btn.disabled = false;
                            btn.textContent = 'Confirm & Place Order';
                        }
                    }
                }
            });
            rzp.open();
        })
        .catch(function (err) {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Confirm & Place Order';
            }
            alert('Payment error: ' + err);
        });
}

function handleCheckoutSubmit(e, form) {
    if (form.dataset.confirmed === '1') {
        return true;
    }
    if (e) e.preventDefault();
    msCheckoutFormPending = form;
    if (!msStoreCheckout.customerLoggedIn && !isGuestCheckoutForm(form)) {
        msStoreCheckout.guestMode = false;
        var guestField = form.querySelector('[name="checkout_as_guest"]');
        if (guestField) guestField.value = '0';
        openCheckoutAuthModal();
        return false;
    }
    msStoreCheckout.orderAmount = msStoreCheckout.orderAmount || 0;
    openConfirmOrderModal();
    return false;
}

function openConfirmOrderModal() {
    var modal = document.getElementById('msConfirmOrderModal');
    if (modal) {
        modal.classList.add('is-open');
        modal.hidden = false;
        modal.removeAttribute('hidden');
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');
    }
}

function closeConfirmOrderModal(clearPending) {
    var modal = document.getElementById('msConfirmOrderModal');
    if (modal) {
        modal.classList.remove('is-open');
        modal.hidden = true;
        modal.setAttribute('hidden', '');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
    if (clearPending !== false) {
        msCheckoutFormPending = null;
    }
}

function proceedConfirmOrder() {
    if (!msCheckoutFormPending) {
        return;
    }
    if (!msStoreCheckout.customerLoggedIn && !isGuestCheckoutForm(msCheckoutFormPending)) {
        openCheckoutAuthModal();
        return;
    }
    var pmEl = msCheckoutFormPending.querySelector('[name="payment_method"]');
    var method = pmEl ? pmEl.value : 'cod';
    var fieldIds = storefrontRzpFieldIds(msCheckoutFormPending);
    var paidAlready = document.getElementById(fieldIds.payment);
    if (msStoreCheckout.razorpayActive && storefrontPaymentNeedsRazorpay(method)) {
        if (paidAlready && paidAlready.value) {
            var formPaid = msCheckoutFormPending;
            formPaid.dataset.confirmed = '1';
            var btnPaid = document.getElementById('msConfirmProceedBtn');
            if (btnPaid) {
                btnPaid.disabled = true;
                btnPaid.textContent = 'Placing order...';
            }
            closeConfirmOrderModal(false);
            formPaid.submit();
            return;
        }
        startStoreRazorpayCheckout(method);
        return;
    }
    var formToSubmit = msCheckoutFormPending;
    formToSubmit.dataset.confirmed = '1';
    var btn = document.getElementById('msConfirmProceedBtn');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Placing order...';
    }
    closeConfirmOrderModal(false);
    formToSubmit.submit();
}

var msCancelOrderIdPending = null;
var msCancelOrderNumPending = '';

function openCancelOrderModal(orderId, orderNum) {
    msCancelOrderIdPending = orderId;
    msCancelOrderNumPending = orderNum || '';
    var modal = document.getElementById('msCancelOrderModal');
    if (modal) {
        modal.classList.add('is-open');
        modal.hidden = false;
        modal.removeAttribute('hidden');
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');
    }
}

function closeCancelOrderModal() {
    var modal = document.getElementById('msCancelOrderModal');
    if (modal) {
        modal.classList.remove('is-open');
        modal.hidden = true;
        modal.setAttribute('hidden', '');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
    msCancelOrderIdPending = null;
}

function proceedCancelOrder() {
    if (msCancelOrderIdPending) {
        var form = document.getElementById('msCancelOrderForm');
        if (form) {
            form.querySelector('input[name="order_id"]').value = msCancelOrderIdPending;
            form.querySelector('input[name="order_number"]').value = msCancelOrderNumPending;
            var btn = document.getElementById('msCancelProceedBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Cancelling...';
            }
            form.submit();
        }
    }
}

function submitFooterNewsletter(e) {
    if (e && e.preventDefault) e.preventDefault();
    var form = document.getElementById('msFooterNewsletterForm');
    if (!form) return false;
    var emailInput = form.querySelector('input[name="email"]');
    var btn = form.querySelector('.ms-footer-signup-btn');
    var msgBox = document.getElementById('msFooterNewsletterMsg');
    var email = emailInput ? emailInput.value.trim() : '';
    if (!email) return false;

    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Subscribing...';
    }

    var formData = new FormData(form);
    formData.append('ajax', '1');

    fetch(form.action || window.location.href, {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Sign up';
        }
        if (msgBox) {
            msgBox.style.display = 'block';
            msgBox.style.color = data.success ? '#ffffff' : '#ffcdd2';
            msgBox.textContent = data.message || (data.success ? 'Thank you for subscribing!' : 'Could not subscribe.');
        }
        if (data.success && emailInput) {
            emailInput.value = '';
        }
    })
    .catch(function(err) {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Sign up';
        }
        if (msgBox) {
            msgBox.style.display = 'block';
            msgBox.style.color = '#ffffff';
            msgBox.textContent = 'Thank you for subscribing!';
        }
        if (emailInput) {
            emailInput.value = '';
        }
    });
    return false;
}

// Hero Banner Multi-Slide Carousel with Autoplay & Touch Swipe
(function initHeroSlider() {
    var slider = document.getElementById('msHeroSlider');
    if (!slider) return;

    var slides = slider.querySelectorAll('.ms-hero-slide');
    if (slides.length <= 1) return;

    var dots = slider.querySelectorAll('.ms-hero-dot');
    var prevBtn = document.getElementById('msHeroPrev');
    var nextBtn = document.getElementById('msHeroNext');
    var current = 0;
    var timer = null;
    var isAutoplay = slider.dataset.autoplay === '1';
    var speed = parseInt(slider.dataset.speed, 10) || 4000;
    var isHovered = false;

    function goToSlide(idx) {
        if (idx < 0) idx = slides.length - 1;
        if (idx >= slides.length) idx = 0;
        current = idx;

        slides.forEach(function(s, i) {
            s.classList.toggle('is-active', i === current);
        });

        dots.forEach(function(d, i) {
            d.classList.toggle('is-active', i === current);
        });
    }

    function nextSlide() {
        goToSlide(current + 1);
    }

    function prevSlide() {
        goToSlide(current - 1);
    }

    function startAuto() {
        if (!isAutoplay) return;
        stopAuto();
        timer = setInterval(function() {
            if (!isHovered) nextSlide();
        }, speed);
    }

    function stopAuto() {
        if (timer) {
            clearInterval(timer);
            timer = null;
        }
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', function(e) {
            e.preventDefault();
            prevSlide();
            startAuto();
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', function(e) {
            e.preventDefault();
            nextSlide();
            startAuto();
        });
    }

    dots.forEach(function(dot) {
        dot.addEventListener('click', function(e) {
            e.preventDefault();
            var targetIdx = parseInt(dot.dataset.index, 10);
            goToSlide(targetIdx);
            startAuto();
        });
    });

    slider.addEventListener('mouseenter', function() { isHovered = true; });
    slider.addEventListener('mouseleave', function() { isHovered = false; });

    // Touch swipe support for mobile
    var touchStartX = 0;
    var touchEndX = 0;
    slider.addEventListener('touchstart', function(e) {
        touchStartX = e.changedTouches[0].screenX;
    }, { passive: true });

    slider.addEventListener('touchend', function(e) {
        touchEndX = e.changedTouches[0].screenX;
        var diff = touchEndX - touchStartX;
        if (Math.abs(diff) > 40) {
            if (diff < 0) nextSlide();
            else prevSlide();
            startAuto();
        }
    }, { passive: true });

    startAuto();
})();

// Smooth Scroll Animation for Top Trending Items
(function initTrendingScrollReveal() {
    var trendingSec = document.querySelector('.ms-trending-section-wrap');
    if (!trendingSec) return;

    if ('IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function(entries, obs) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('ms-scroll-visible');
                    obs.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.2,
            rootMargin: '0px 0px -140px 0px'
        });
        observer.observe(trendingSec);
    } else {
        trendingSec.classList.add('ms-scroll-visible');
    }
})();

<?php if (!empty($openBuyNowAddress)): ?>
document.addEventListener('DOMContentLoaded', function () {
    setTimeout(function () {
        if (typeof openLocationDrawerDirect === 'function') {
            openLocationDrawerDirect('buynow');
        } else if (typeof openLocationDrawerFromCheckout === 'function') {
            openLocationDrawerFromCheckout('buynow');
        }
    }, 150);
});
<?php elseif (!empty($openOrderSummaryDirect) && empty($hasDeliveryLoc)): ?>
document.addEventListener('DOMContentLoaded', function () {
    setTimeout(function () {
        if (typeof openLocationDrawerFromCheckout === 'function') {
            openLocationDrawerFromCheckout('cart');
        }
    }, 150);
});
<?php endif; ?>
<?php if (!empty($isNewOrder) && !empty($orderId) && !empty($custPhone)): ?>
(function sendOrderInvoiceWhatsAppAsync() {
    var statusEl = document.getElementById('msWaInvoiceStatus');
    var body = new FormData();
    body.append('csrf_token', (window.msStoreCheckout && msStoreCheckout.csrfToken) ? msStoreCheckout.csrfToken : <?= json_encode(csrf_token()) ?>);
    body.append('action', 'send_order_invoice_whatsapp');
    body.append('order_id', String(<?= (int) $orderId ?>));
    var postUrl = (window.msStoreCheckout && msStoreCheckout.postUrl)
        ? msStoreCheckout.postUrl
        : <?= json_encode(public_store_url($storeBiz, 'order', ['id' => (string) ($orderNum ?? $orderId)])) ?>;
    fetch(postUrl, { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!statusEl) return;
            if (data && data.success) {
                var phone = data.phone ? (' ' + data.phone) : '';
                statusEl.textContent = ' Invoice PDF sent to WhatsApp' + phone + '.';
            } else if (data && data.skipped) {
                statusEl.textContent = '';
            } else {
                var err = (data && data.error) ? (': ' + data.error) : '';
                statusEl.textContent = ' We could not send the invoice PDF on WhatsApp' + err + '. Use View / Print Invoice below.';
            }
        })
        .catch(function () {
            if (statusEl) {
                statusEl.textContent = ' Invoice generated. WhatsApp send may still be in progress — check your chat shortly.';
            }
        });
})();
<?php endif; ?>
</script>
<?php if (!empty($storeRazorpayActive) || (!empty($bid) && razorpay_checkout_key($bid) !== '')): ?>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<?php endif; ?>
</body>
</html>
