<?php
/**
 * OminiFlow POS - Storefront Submenus AJAX API
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/storefront_db.php';

header('Content-Type: application/json');

if (!is_authenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$bid = current_business_id();
if ($bid <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid business context']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $brand = get_mobile_store_settings($bid);
    echo json_encode([
        'success' => true,
        'show_submenus' => !empty($brand['show_submenus']),
        'submenus' => get_storefront_submenus($bid, false),
        'tree' => get_storefront_submenu_tree($bid, true),
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$action = (string) ($_POST['action'] ?? '');

if ($action === 'save') {
    $res = save_storefront_submenu($bid, [
        'id' => !empty($_POST['id']) ? (int) $_POST['id'] : 0,
        'name' => $_POST['name'] ?? '',
        'parent_id' => !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null,
        'link_url' => $_POST['link_url'] ?? '',
        'sort_order' => isset($_POST['sort_order']) && $_POST['sort_order'] !== '' ? (int) $_POST['sort_order'] : null,
        'is_active' => isset($_POST['is_active']) ? (!empty($_POST['is_active']) ? 1 : 0) : 1,
    ]);
    if (empty($res['success'])) {
        echo json_encode($res);
        exit;
    }
    echo json_encode([
        'success' => true,
        'id' => $res['id'],
        'submenus' => get_storefront_submenus($bid, false),
        'tree' => get_storefront_submenu_tree($bid, true),
    ]);
    exit;
}

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid submenu ID']);
        exit;
    }
    delete_storefront_submenu($bid, $id);
    echo json_encode([
        'success' => true,
        'submenus' => get_storefront_submenus($bid, false),
        'tree' => get_storefront_submenu_tree($bid, true),
    ]);
    exit;
}

if ($action === 'toggle_bar') {
    $show = !empty($_POST['show_submenus']) ? 1 : 0;
    ensure_mobile_store_row($bid);
    $db = get_db();
    $db->prepare('UPDATE mobile_store_settings SET show_submenus = :val, updated_at = NOW() WHERE business_id = :bid')
        ->execute(['val' => $show, 'bid' => $bid]);
    echo json_encode([
        'success' => true,
        'show_submenus' => $show === 1,
    ]);
    exit;
}

if ($action === 'save_theme') {
    $bg = normalize_hex_color((string) ($_POST['submenu_bg_color'] ?? '#ffffff'), '#ffffff');
    $fg = normalize_hex_color((string) ($_POST['submenu_text_color'] ?? '#1e293b'), '#1e293b');
    ensure_mobile_store_row($bid);
    $db = get_db();
    $db->prepare('UPDATE mobile_store_settings SET submenu_bg_color = :bg, submenu_text_color = :fg, updated_at = NOW() WHERE business_id = :bid')
        ->execute(['bg' => $bg, 'fg' => $fg, 'bid' => $bid]);
    echo json_encode([
        'success' => true,
        'submenu_bg_color' => $bg,
        'submenu_text_color' => $fg,
    ]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Unknown action']);
