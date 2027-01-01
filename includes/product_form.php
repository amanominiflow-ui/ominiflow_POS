<?php
/**
 * Shared Zoho-style New Item / Edit Item form.
 * Expects: $isEdit, $product, $categories, $vendors, $taxRates, $brands, $manufacturers, $productImages, $errors
 */

declare(strict_types=1);

if (!function_exists('product_form_val')) {
    function product_form_val(string $key, string $default = ''): string {
        global $product;
        if (isset($_SESSION['old_input'][$key]) || $_SERVER['REQUEST_METHOD'] === 'POST') {
            return old($key, $default);
        }
        if (is_array($product ?? null) && isset($product[$key]) && $product[$key] !== null && $product[$key] !== '') {
            return (string) $product[$key];
        }
        return $default;
    }
}

$isEdit = !empty($isEdit);
$product = is_array($product ?? null) ? $product : [];
$errors = $errors ?? [];
$showOnStoreChecked = ($_SERVER['REQUEST_METHOD'] === 'POST')
    ? !empty($_POST['show_on_store'])
    : ($isEdit ? ((int)($product['show_on_store'] ?? 1) === 1) : true);
$units = ['pcs', 'box', 'dz', 'kg', 'g', 'mg', 'lb', 'ml', 'l', 'm', 'cm', 'ft', 'in', 'sqft', 'sqm'];
$salesAccounts = ['Sales', 'Other Charges', 'Shipping Charge', 'Discount'];
$purchaseAccounts = ['Cost of Goods Sold', 'Inventory Asset', 'Freight', 'Purchase'];
$inventoryAccounts = ['Inventory Asset', 'Finished Goods', 'Raw Materials', 'Stock in Hand'];

$taxRates = is_array($taxRates ?? null) ? $taxRates : [];
$taxSeen = [];
$taxRatesDeduped = [];
foreach ($taxRates as $tr) {
    if (!is_array($tr)) {
        continue;
    }
    $taxKey = strtolower((string) ($tr['type'] ?? 'gst')) . '|' . number_format((float) ($tr['rate'] ?? 0), 2, '.', '');
    if (isset($taxSeen[$taxKey])) {
        continue;
    }
    $taxSeen[$taxKey] = true;
    $taxRatesDeduped[] = $tr;
}
$taxRates = $taxRatesDeduped;

$gstRates = array_values(array_filter($taxRates ?? [], static fn($t) => in_array(($t['type'] ?? ''), ['gst', 'exempt'], true)));
if (!$gstRates) {
    $gstRates = $taxRates ?? [];
}

/** Inter dropdown: same % slabs as intra (IGST row when present, else same rate row). */
$interRates = [];
foreach ($gstRates as $g) {
    $rate = (float) ($g['rate'] ?? 0);
    $matched = null;
    foreach ($taxRates as $tr) {
        if (($tr['type'] ?? '') === 'igst' && (float) ($tr['rate'] ?? -1) === $rate) {
            $matched = $tr;
            break;
        }
    }
    $interRates[] = $matched ?? $g;
}

$itemKind = product_form_val('item_kind', 'goods');
$itemType = product_form_val('product_type') === 'variable' ? 'variants' : product_form_val('item_type', 'single');
$taxPref = product_form_val('tax_preference', 'taxable');
$salesOn = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['sales_enabled']) : ((int) ($product['sales_enabled'] ?? 1) === 1);
$purchaseOn = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['purchase_enabled']) : ((int) ($product['purchase_enabled'] ?? 1) === 1);
$trackOn = $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['track_inventory']) : ((int) ($product['track_inventory'] ?? 1) === 1);
if ($itemKind === 'service') {
    $trackOn = false;
}
$returnable = $_SERVER['REQUEST_METHOD'] === 'POST' ? (($_POST['returnable'] ?? '1') === '1') : ((int) ($product['returnable'] ?? 1) === 1);

$identifiers = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifiers = array_values(array_filter(array_map('trim', (array) ($_POST['identifiers'] ?? []))));
} elseif (!empty($product['extra_identifiers'])) {
    $decoded = json_decode((string) $product['extra_identifiers'], true);
    $identifiers = is_array($decoded) ? $decoded : [];
}
if (!$identifiers && !empty($product['barcode'])) {
    $identifiers = [(string) $product['barcode']];
}

$frontImg = $product['image_path'] ?? '';
$rearImg = $product['rear_image_path'] ?? '';
$videoPath = $product['video_path'] ?? '';
$videoUrl = $product['video_url'] ?? '';
$otherImgs = [];
foreach ($productImages ?? [] as $im) {
    if (($im['kind'] ?? '') === 'front') {
        $frontImg = $im['path'];
    } elseif (($im['kind'] ?? '') === 'rear') {
        $rearImg = $im['path'];
    } else {
        $otherImgs[] = $im;
    }
}

$defaultIntra = product_form_val('intra_tax_rate_id');
$defaultInter = product_form_val('inter_tax_rate_id');
if ($defaultIntra === '' && $gstRates) {
    foreach ($gstRates as $g) {
        if ((float) $g['rate'] === 0.0) {
            $defaultIntra = (string) $g['id'];
            break;
        }
    }
    if ($defaultIntra === '') {
        $defaultIntra = (string) $gstRates[0]['id'];
    }
}
if ($defaultInter === '' && $interRates) {
    foreach ($interRates as $g) {
        if ((float) $g['rate'] === 0.0) {
            $defaultInter = (string) $g['id'];
            break;
        }
    }
    if ($defaultInter === '') {
        $defaultInter = (string) $interRates[0]['id'];
    }
} elseif ($defaultInter !== '' && $interRates) {
    $interIds = array_map(static fn($t) => (string) (int) $t['id'], $interRates);
    if (!in_array($defaultInter, $interIds, true)) {
        $savedRate = null;
        foreach ($taxRates as $tr) {
            if ((string) (int) $tr['id'] === $defaultInter) {
                $savedRate = (float) ($tr['rate'] ?? 0);
                break;
            }
        }
        if ($savedRate !== null) {
            foreach ($interRates as $g) {
                if ((float) ($g['rate'] ?? -1) === $savedRate) {
                    $defaultInter = (string) $g['id'];
                    break;
                }
            }
        }
    }
}

// Load variant attributes for edit mode or POST re-fill
$variantAttrs = [];
$existingVariants = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $attrNames = (array) ($_POST['attr_name'] ?? []);
    $attrOpts = (array) ($_POST['attr_options'] ?? []);
    foreach ($attrNames as $ai => $an) {
        $an = trim((string) $an);
        $opts = $attrOpts[$ai] ?? '';
        if (is_string($opts)) {
            $opts = array_values(array_filter(array_map('trim', explode(',', $opts))));
        } else {
            $opts = array_values(array_filter(array_map('trim', (array) $opts)));
        }
        if (empty($opts)) continue;
        if ($an === '' || strtolower($an) === 'eg: color' || strtolower($an) === 'select attribute') {
            $an = ($ai === 0) ? 'Color' : ('Attribute ' . ($ai + 1));
        }
        $variantAttrs[] = ['name' => $an, 'options' => $opts];
    }
} elseif ($isEdit && !empty($product['id']) && ($product['product_type'] ?? 'simple') === 'variable') {
    $variantAttrs = function_exists('get_product_attributes') ? get_product_attributes((int) $product['id']) : [];
    // Normalize format
    $normalized = [];
    foreach ($variantAttrs as $va) {
        $opts = [];
        foreach (($va['options'] ?? []) as $o) {
            $opts[] = is_array($o) ? ($o['value'] ?? '') : (string) $o;
        }
        $normalized[] = ['name' => $va['attribute_name'] ?? ($va['name'] ?? ''), 'options' => $opts];
    }
    $variantAttrs = $normalized;
    $existingVariants = function_exists('get_product_variants') ? get_product_variants((int) $product['id']) : [];
}
$variantAttrNames = ['Color', 'Size', 'Material', 'Style', 'Title', 'Pattern', 'Weight'];
?>
<style>
/* Single Item vs Contains Variants */
.item-toggles { display: flex !important; border: 1px solid #cbd5e1 !important; border-radius: 6px !important; overflow: hidden !important; width: fit-content !important; margin-bottom: 16px !important; background: #fff !important; }
.item-tog { padding: 8px 18px !important; border: none !important; background: transparent !important; font-size: 13px !important; font-weight: 600 !important; color: #475569 !important; cursor: pointer !important; transition: all 0.15s ease !important; }
.item-tog.on { background: #2563eb !important; color: #ffffff !important; }
.item-tog + .item-tog { border-left: 1px solid #cbd5e1 !important; }

.variants-only { display: none; }
.item-type-variants .variants-only { display: block !important; }
.item-type-variants .variants-only.item-2 { display: grid !important; }
.item-type-variants .single-only { display: none !important; }

.variations-sec {
    background: #f8fafc !important;
    border: 1px solid #e2e8f0 !important;
    border-radius: 8px !important;
    padding: 16px 20px !important;
    margin-top: 14px !important;
    margin-bottom: 20px !important;
}
.variation-attr-row {
    display: grid !important;
    grid-template-columns: 200px 1fr 36px !important;
    gap: 16px !important;
    align-items: flex-start !important;
    margin-bottom: 12px !important;
}
.tag-input-wrap {
    display: flex !important;
    flex-wrap: wrap !important;
    align-items: center !important;
    gap: 6px !important;
    min-height: 40px !important;
    padding: 4px 8px !important;
    border: 1px solid #cbd5e1 !important;
    border-radius: 6px !important;
    background: #ffffff !important;
    cursor: text !important;
}
.tag-input-wrap:focus-within {
    border-color: #3b82f6 !important;
    box-shadow: 0 0 0 3px rgba(59,130,246,.15) !important;
}
.tag-chip {
    display: inline-flex !important;
    align-items: center !important;
    gap: 4px !important;
    background: #e0e7ff !important;
    color: #3730a3 !important;
    border-radius: 4px !important;
    padding: 3px 8px !important;
    font-size: 12.5px !important;
    font-weight: 600 !important;
}
.tag-chip .tag-remove {
    cursor: pointer !important;
    font-size: 14px !important;
    color: #6366f1 !important;
    line-height: 1 !important;
    padding: 0 2px !important;
    border: none !important;
    background: none !important;
}
.tag-chip .tag-remove:hover { color: #dc2626 !important; }
.tag-input-field {
    border: none !important;
    outline: none !important;
    font: inherit !important;
    font-size: 13px !important;
    flex: 1 !important;
    min-width: 80px !important;
    padding: 4px !important;
    background: transparent !important;
}
.attr-remove-btn {
    width: 36px !important;
    height: 40px !important;
    background: none !important;
    border: none !important;
    color: #94a3b8 !important;
    font-size: 20px !important;
    cursor: pointer !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    margin-top: 24px !important;
}
.attr-remove-btn:hover { color: #ef4444 !important; }
.add-attr-link {
    background: none !important;
    border: 0 !important;
    color: #2563eb !important;
    font-weight: 600 !important;
    font-size: 13px !important;
    cursor: pointer !important;
    padding: 0 !important;
    margin-top: 10px !important;
    display: inline-block !important;
}
.add-attr-link:hover { color: #1d4ed8 !important; }
.variant-table-wrap { margin-top: 18px !important; overflow-x: auto !important; }
.variant-table { width: 100% !important; border-collapse: collapse !important; font-size: 13px !important; }
.variant-table th { background: #f1f5f9 !important; color: #475569 !important; font-weight: 700 !important; text-align: left !important; padding: 9px 12px !important; border: 1px solid #e2e8f0 !important; }
.variant-table td { padding: 8px 12px !important; border: 1px solid #e2e8f0 !important; background: #fff !important; }
.variant-table td input { width: 100% !important; border: 1px solid #cbd5e1 !important; border-radius: 5px !important; padding: 6px 10px !important; font: inherit !important; font-size: 13px !important; }

/* Custom Combobox Dropdown for Brand & Manufacturer */
.custom-combobox-wrap { position: relative !important; width: 100% !important; }
.custom-combobox-wrap .combobox-input { width: 100% !important; padding-right: 32px !important; }
.combobox-toggle-btn { position: absolute !important; right: 8px !important; top: 50% !important; transform: translateY(-50%) !important; background: none !important; border: none !important; cursor: pointer !important; color: #64748b !important; display: flex !important; align-items: center !important; justify-content: center !important; padding: 4px !important; border-radius: 4px !important; z-index: 2 !important; }
.combobox-toggle-btn:hover { color: #1e293b !important; background: #f1f5f9 !important; }
.combobox-dropdown { position: absolute !important; top: calc(100% + 4px) !important; left: 0 !important; right: 0 !important; background: #ffffff !important; border: 1px solid #cbd5e1 !important; border-radius: 6px !important; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05) !important; z-index: 999 !important; max-height: 220px !important; overflow-y: auto !important; }
.combobox-item { padding: 8px 12px !important; font-size: 13.5px !important; color: #1e293b !important; cursor: pointer !important; transition: background 0.1s ease !important; display: flex !important; align-items: center !important; justify-content: space-between !important; }
.combobox-item:hover, .combobox-item.active { background: #f1f5f9 !important; color: #2563eb !important; font-weight: 600 !important; }
.combobox-empty { padding: 10px 12px !important; font-size: 13px !important; color: #94a3b8 !important; text-align: center !important; }
.combobox-add-action { padding: 8px 12px !important; font-size: 13px !important; color: #2563eb !important; background: #f8fafc !important; border-top: 1px solid #e2e8f0 !important; cursor: pointer !important; font-weight: 600 !important; }
.combobox-add-action:hover { background: #eff6ff !important; color: #1d4ed8 !important; }
</style>

<div class="item-sheet <?= $itemType === 'variants' ? 'item-type-variants' : '' ?>" id="itemSheet">
    <div class="item-top">
        <div>
            <div class="item-row">
                <label class="item-label req" for="name">Name*</label>
                <input class="item-input <?= !empty($errors['name']) ? 'is-invalid' : '' ?>" type="text" id="name" name="name" value="<?= e(product_form_val('name')) ?>" required>
                <?php if (!empty($errors['name'])): ?><div class="item-err"><?= e($errors['name']) ?></div><?php endif; ?>
            </div>
            <div class="item-row">
                <label class="item-label">Type</label>
                <div class="item-radio">
                    <label><input type="radio" name="item_kind" value="goods" <?= $itemKind !== 'service' ? 'checked' : '' ?>> Goods</label>
                    <label><input type="radio" name="item_kind" value="service" <?= $itemKind === 'service' ? 'checked' : '' ?>> Service</label>
                </div>
            </div>
            <div class="item-2">
                <div class="item-row">
                    <label class="item-label" for="category_id">Category</label>
                    <select class="item-select" id="category_id" name="category_id">
                        <option value="">Select a category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= product_form_val('category_id') === (string) $cat['id'] ? 'selected' : '' ?>><?= e((string) $cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="item-row">
                    <label class="item-label" for="brand">Brand</label>
                    <div class="custom-combobox-wrap" id="brandCombobox" data-kind="brand">
                        <input class="item-input combobox-input" type="text" id="brand" name="brand" value="<?= e(product_form_val('brand')) ?>" placeholder="Select or Add Brand" autocomplete="off">
                        <button type="button" class="combobox-toggle-btn" tabindex="-1" title="Show saved brands">
                            <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </button>
                        <div class="combobox-dropdown" style="display:none;">
                            <div class="combobox-items-list">
                                <?php if (!empty($brands)): ?>
                                    <?php foreach ($brands as $b): ?>
                                        <div class="combobox-item" data-value="<?= e($b) ?>"><?= e($b) ?></div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="combobox-empty">No saved brands found</div>
                                <?php endif; ?>
                            </div>
                            <div class="combobox-add-action" style="display:none;">
                                <span class="combobox-add-text">+ Add "<b class="combobox-typed-val"></b>"</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="item-2">
                <div class="item-row">
                    <label class="item-label" for="manufacturer">Manufacturer</label>
                    <div class="custom-combobox-wrap" id="mfrCombobox" data-kind="manufacturer">
                        <input class="item-input combobox-input" type="text" id="manufacturer" name="manufacturer" value="<?= e(product_form_val('manufacturer')) ?>" placeholder="Select or Add Manufacturer" autocomplete="off">
                        <button type="button" class="combobox-toggle-btn" tabindex="-1" title="Show saved manufacturers">
                            <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </button>
                        <div class="combobox-dropdown" style="display:none;">
                            <div class="combobox-items-list">
                                <?php if (!empty($manufacturers)): ?>
                                    <?php foreach ($manufacturers as $m): ?>
                                        <div class="combobox-item" data-value="<?= e($m) ?>"><?= e($m) ?></div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="combobox-empty">No saved manufacturers found</div>
                                <?php endif; ?>
                            </div>
                            <div class="combobox-add-action" style="display:none;">
                                <span class="combobox-add-text">+ Add "<b class="combobox-typed-val"></b>"</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="item-row">
                    <label class="item-label" for="hsn_code">HSN Code</label>
                    <div class="item-hsn">
                        <input class="item-input" type="text" id="hsn_code" name="hsn_code" value="<?= e(product_form_val('hsn_code')) ?>">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7" stroke-width="2"/><path stroke-width="2" d="M20 20l-3-3"/></svg>
                    </div>
                </div>
            </div>
            <div class="item-row">
                <label class="item-label req" for="tax_preference">Tax Preference*</label>
                <select class="item-select" id="tax_preference" name="tax_preference" style="max-width:280px">
                    <option value="taxable" <?= $taxPref !== 'non_taxable' ? 'selected' : '' ?>>Taxable</option>
                    <option value="non_taxable" <?= $taxPref === 'non_taxable' ? 'selected' : '' ?>>Non-Taxable</option>
                </select>
            </div>
        </div>

        <div class="item-uploads">
            <div class="item-pair">
                <div class="item-drop" id="frontDrop">
                    <?php if ($frontImg): ?><img src="<?= asset($frontImg) ?>" alt=""><?php else: ?><span class="item-drop-btn">Upload Front Image</span><?php endif; ?>
                    <input type="file" name="image_front" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="item-drop" id="rearDrop">
                    <?php if ($rearImg): ?><img src="<?= asset($rearImg) ?>" alt=""><?php else: ?><span class="item-drop-btn">Upload Rear Image</span><?php endif; ?>
                    <input type="file" name="image_rear" accept="image/jpeg,image/png,image/webp">
                </div>
            </div>
            <div class="item-drop tall" id="otherDrop">
                <svg width="28" height="28" fill="none" stroke="#94a3b8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M7 16a4 4 0 01-.88-7.9A5 5 0 1115.9 6h.1a5 5 0 011 9.9M12 12v9m0-9l-3 3m3-3l3 3"/></svg>
                <div><strong>Drag &amp; Drop Images.</strong> You can add up to 15 images including front, rear and other images, each not exceeding 5 MB.</div>
                <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
            </div>
            <?php if ($otherImgs): ?>
                <div class="item-thumbs">
                    <?php foreach ($otherImgs as $im): ?>
                        <div class="item-thumb">
                            <img src="<?= asset($im['path']) ?>" alt="">
                            <label><input type="checkbox" name="remove_image_ids[]" value="<?= (int) $im['id'] ?>"> Remove</label>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Product Video Upload Section (Single Video) -->
            <div class="item-drop item-video-drop" id="videoDrop" style="min-height:92px;flex-direction:column;gap:8px;position:relative;background:#faf5ff;border-color:#c084fc;padding:12px;">
                <?php if ($videoPath): ?>
                    <div style="width:100%;display:flex;flex-direction:column;align-items:center;gap:8px;">
                        <video src="<?= asset($videoPath) ?>" controls style="max-width:100%;max-height:120px;border-radius:6px;background:#000;"></video>
                        <div style="display:flex;align-items:center;justify-content:space-between;width:100%;font-size:12px;z-index:2;position:relative;">
                            <label style="display:inline-flex;align-items:center;gap:5px;color:#dc2626;cursor:pointer;font-weight:600;">
                                <input type="checkbox" name="remove_video" value="1"> Remove Video
                            </label>
                            <span style="color:#7e22ce;font-weight:600;">Click below to replace</span>
                        </div>
                    </div>
                <?php else: ?>
                    <div style="display:flex;align-items:center;gap:10px;">
                        <div style="width:36px;height:36px;border-radius:50%;background:#ede9fe;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <svg width="20" height="20" fill="none" stroke="#7c3aed" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                        </div>
                        <div style="text-align:left;">
                            <div style="font-size:13px;font-weight:700;color:#581c87;">Upload Product Video</div>
                            <div style="font-size:11.5px;color:#7e22ce;">Add 1 video (MP4, WebM, up to 100MB)</div>
                        </div>
                    </div>
                <?php endif; ?>
                <input type="file" name="product_video" accept="video/mp4,video/webm,video/quicktime,video/ogg">
            </div>
        </div>
    </div>

    <div class="item-sec">
        <div class="item-toggles">
            <button type="button" class="item-tog <?= $itemType !== 'variants' ? 'on' : '' ?>" data-item-type="single">Single Item</button>
            <button type="button" class="item-tog <?= $itemType === 'variants' ? 'on' : '' ?>" data-item-type="variants">Contains Variants</button>
        </div>
        <input type="hidden" name="item_type" id="item_type" value="<?= e($itemType === 'variants' ? 'variants' : 'single') ?>">
        <div class="item-2">
            <div class="item-row">
                <label class="item-label req" for="unit">Unit*</label>
                <select class="item-select" id="unit" name="unit">
                    <?php foreach ($units as $u): ?>
                        <option value="<?= e($u) ?>" <?= product_form_val('unit', 'pcs') === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="item-row single-only">
                <label class="item-label" for="sku">SKU</label>
                <input class="item-input" type="text" id="sku" name="sku" value="<?= e(product_form_val('sku')) ?>" style="text-transform:uppercase">
                <?php if (!empty($errors['sku'])): ?><div class="item-err"><?= e($errors['sku']) ?></div><?php endif; ?>
            </div>
        </div>
        <div id="identWrap" class="single-only">
            <?php foreach ($identifiers as $ident): ?>
                <div class="item-ident">
                    <input class="item-input" type="text" name="identifiers[]" value="<?= e((string) $ident) ?>" placeholder="UPC / EAN / ISBN">
                    <button type="button" class="ident-remove" aria-label="Remove">&times;</button>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="item-link single-only" id="addIdent">+ Add Identifier</button>

        <!-- Variations Section (visible only in "Contains Variants" mode) -->
        <div class="variations-sec variants-only" id="variationsSec" style="<?= $itemType !== 'variants' ? 'display:none;' : '' ?>">
            <div class="item-sec-title">Variations</div>
            <div class="variation-attrs-wrap" id="attrsWrap">
                <?php if (!empty($variantAttrs)): ?>
                    <?php foreach ($variantAttrs as $ai => $attr): ?>
                    <div class="variation-attr-row" data-attr-index="<?= $ai ?>">
                        <div>
                            <label class="item-label req">Attribute*</label>
                            <select class="item-select attr-name-select" name="attr_name[<?= $ai ?>]">
                                <option value="">Select attribute</option>
                                <?php foreach ($variantAttrNames as $van): ?>
                                    <option value="<?= e($van) ?>" <?= strcasecmp($attr['name'], $van) === 0 ? 'selected' : '' ?>><?= e($van) ?></option>
                                <?php endforeach; ?>
                                <?php 
                                    $isPredefined = false;
                                    foreach ($variantAttrNames as $van) {
                                        if (strcasecmp($attr['name'], $van) === 0) {
                                            $isPredefined = true;
                                            break;
                                        }
                                    }
                                    if (!$isPredefined && $attr['name'] !== '' && strtolower($attr['name']) !== 'eg: color'): 
                                ?>
                                    <option value="<?= e($attr['name']) ?>" selected><?= e($attr['name']) ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div>
                            <label class="item-label req">Options*</label>
                            <input type="hidden" name="attr_options[<?= $ai ?>]" class="attr-options-hidden" value="<?= e(implode(',', $attr['options'])) ?>">
                            <div class="tag-input-wrap" data-attr="<?= $ai ?>">
                                <?php foreach ($attr['options'] as $opt): ?>
                                    <span class="tag-chip"><?= e($opt) ?><button type="button" class="tag-remove">&times;</button></span>
                                <?php endforeach; ?>
                                <input type="text" class="tag-input-field" placeholder="Type and press Enter">
                            </div>
                        </div>
                        <button type="button" class="attr-remove-btn" title="Remove attribute">&times;</button>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="variation-attr-row" data-attr-index="0">
                        <div>
                            <label class="item-label req">Attribute*</label>
                            <select class="item-select attr-name-select" name="attr_name[0]">
                                <option value="">Select attribute</option>
                                <?php foreach ($variantAttrNames as $van): ?>
                                    <option value="<?= e($van) ?>" <?= $van === 'Color' ? 'selected' : '' ?>><?= e($van) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="item-label req">Options*</label>
                            <input type="hidden" name="attr_options[0]" class="attr-options-hidden" value="">
                            <div class="tag-input-wrap" data-attr="0">
                                <input type="text" class="tag-input-field" placeholder="Type and press Enter">
                            </div>
                        </div>
                        <button type="button" class="attr-remove-btn" title="Remove attribute">&times;</button>
                    </div>
                <?php endif; ?>
            </div>
            <button type="button" class="add-attr-link" id="addAttrBtn">⊕ Add more attributes</button>

            <div class="variant-table-wrap" id="variantTableWrap" style="<?= empty($existingVariants) ? 'display:none;' : '' ?>">
                <div style="font-weight:700;font-size:13.5px;color:#1e293b;margin:16px 0 10px;">Variant Combinations, Images & Pricing</div>
                <table class="variant-table">
                    <thead>
                        <tr>
                            <th style="width:52px;text-align:center;">Image</th>
                            <th>Variant</th>
                            <th style="width:140px;">Video SKU (OCR)</th>
                            <th>SKU</th>
                            <th>Selling Price (₹)</th>
                            <th>Cost Price (₹)</th>
                            <th>Stock</th>
                        </tr>
                    </thead>
                    <tbody id="variantTableBody">
                        <?php foreach ($existingVariants as $vi => $ev): ?>
                        <tr data-combo="<?= e((string)($ev['attribute_values'] ?? '')) ?>">
                            <td class="variant-img-cell">
                                <div class="variant-img-picker">
                                    <label class="variant-img-label" title="Upload variant image">
                                        <input type="file" name="variant_image[<?= $vi ?>]" class="variant-img-input" accept="image/jpeg,image/png,image/webp,image/jpg" style="display:none;">
                                        <div class="variant-img-preview <?= !empty($ev['image_path']) ? 'has-img' : '' ?>">
                                            <?php if (!empty($ev['image_path'])): ?>
                                                <img src="<?= asset($ev['image_path']) ?>" alt="Variant">
                                            <?php else: ?>
                                                <svg width="18" height="18" fill="none" stroke="#94a3b8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            <?php endif; ?>
                                        </div>
                                    </label>
                                    <input type="hidden" name="variant_image_existing[<?= $vi ?>]" class="variant-existing-img" value="<?= e((string)($ev['image_path'] ?? '')) ?>">
                                    <input type="hidden" name="variant_image_remove[<?= $vi ?>]" class="variant-remove-img" value="0">
                                    <?php if (!empty($ev['image_path'])): ?>
                                        <button type="button" class="variant-img-del-btn" title="Remove image">&times;</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="variant-name-cell"><?= e((string) $ev['variant_name']) ?></td>
                            <td><input type="text" name="variant_video_sku[<?= $vi ?>]" value="<?= e((string) ($ev['video_sku'] ?? '')) ?>" placeholder="e.g. <?= e((string)($product['sku'] ?? 'SKU')) ?>-MRN" style="text-transform:uppercase" title="Video/OCR lookup SKU"></td>
                            <td><input type="text" name="variant_sku[<?= $vi ?>]" value="<?= e((string) $ev['sku']) ?>" style="text-transform:uppercase"></td>
                            <td><input type="number" step="0.01" min="0" name="variant_selling_price[<?= $vi ?>]" value="<?= e((string) $ev['selling_price']) ?>" placeholder="0.00"></td>
                            <td><input type="number" step="0.01" min="0" name="variant_cost_price[<?= $vi ?>]" value="<?= e((string) $ev['cost_price']) ?>" placeholder="0.00"></td>
                            <td><input type="number" min="0" name="variant_stock[<?= $vi ?>]" value="<?= e((string) ($ev['stock_quantity'] ?? 0)) ?>" placeholder="0"></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>


    <div class="item-sec">
        <div class="item-sec-title">Item Description</div>
        <textarea class="item-textarea" name="description" placeholder=""><?= e(product_form_val('description')) ?></textarea>
    </div>

    <div class="item-sec">
        <label class="item-check-title"><input type="checkbox" name="sales_enabled" value="1" <?= $salesOn ? 'checked' : '' ?> data-toggle="#salesBlock"> Sales Information</label>
        <div id="salesBlock" class="<?= $salesOn ? '' : 'item-hidden' ?>">
            <div class="item-2 single-only">
                <div class="item-row">
                    <label class="item-label req">Selling Price*</label>
                    <div class="item-prefix"><span>INR</span><input class="item-input" type="number" step="0.01" min="0" name="selling_price" value="<?= e(product_form_val('selling_price', '0.00')) ?>"></div>
                    <?php if (!empty($errors['selling_price'])): ?><div class="item-err"><?= e($errors['selling_price']) ?></div><?php endif; ?>
                </div>
                <div class="item-row">
                    <label class="item-label">MRP</label>
                    <input class="item-input" type="number" step="0.01" min="0" name="mrp" value="<?= e(product_form_val('mrp')) ?>">
                </div>
            </div>
            <div class="item-2" style="margin-top: 12px;">
                <div class="item-row">
                    <label class="item-label">Delivery Charge</label>
                    <div class="item-prefix"><span>INR</span><input class="item-input" type="number" step="0.01" min="0" name="delivery_charge" value="<?= e(product_form_val('delivery_charge', '0.00')) ?>" placeholder="0.00"></div>
                    <small style="color: #64748b; font-size: 11px; margin-top: 4px; display: block;">Extra delivery charge added to order total in POS & store</small>
                </div>
                <div class="item-row">
                </div>
            </div>
            <div class="item-2">
                <div class="item-row">
                    <label class="item-label req">Account*</label>
                    <select class="item-select" name="sales_account">
                        <?php foreach ($salesAccounts as $a): ?>
                            <option <?= product_form_val('sales_account', 'Sales') === $a ? 'selected' : '' ?>><?= e($a) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="item-row">
                    <label class="item-label">Description</label>
                    <textarea class="item-textarea" name="sales_description"><?= e(product_form_val('sales_description')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="item-sec">
        <label class="item-check-title"><input type="checkbox" name="purchase_enabled" value="1" <?= $purchaseOn ? 'checked' : '' ?> data-toggle="#purchaseBlock"> Purchase Information</label>
        <div id="purchaseBlock" class="<?= $purchaseOn ? '' : 'item-hidden' ?>">
            <div class="item-2">
                <div class="item-row single-only">
                    <label class="item-label req">Cost Price*</label>
                    <div class="item-prefix"><span>INR</span><input class="item-input" type="number" step="0.01" min="0" name="cost_price" value="<?= e(product_form_val('cost_price', '0.00')) ?>"></div>
                </div>
                <div class="item-row">
                    <label class="item-label req">Account*</label>
                    <select class="item-select" name="purchase_account">
                        <?php foreach ($purchaseAccounts as $a): ?>
                            <option <?= product_form_val('purchase_account', 'Cost of Goods Sold') === $a ? 'selected' : '' ?>><?= e($a) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="item-2">
                <div class="item-row">
                    <label class="item-label">Description</label>
                    <textarea class="item-textarea" name="purchase_description"><?= e(product_form_val('purchase_description')) ?></textarea>
                </div>
                <div class="item-row">
                    <label class="item-label">Preferred Vendor</label>
                    <select class="item-select" name="preferred_vendor_id">
                        <option value="">Select a vendor</option>
                        <?php foreach ($vendors as $v): ?>
                            <option value="<?= (int) $v['id'] ?>" <?= product_form_val('preferred_vendor_id') === (string) $v['id'] ? 'selected' : '' ?>><?= e((string) $v['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="item-sec" id="taxRatesBlock">
        <div class="item-sec-title">Default Tax Rates</div>
        <div class="item-2">
            <div class="item-row">
                <label class="item-label">Intra State Tax Rate</label>
                <select class="item-select" name="intra_tax_rate_id">
                    <?php foreach ($gstRates as $tr): ?>
                        <option value="<?= (int) $tr['id'] ?>" <?= $defaultIntra === (string) $tr['id'] ? 'selected' : '' ?>><?= e((string) $tr['name']) ?> (<?= e((string) $tr['rate']) ?>%)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="item-row">
                <label class="item-label">Inter State Tax Rate</label>
                <select class="item-select" name="inter_tax_rate_id">
                    <?php foreach ($interRates as $tr): ?>
                        <option value="<?= (int) $tr['id'] ?>" <?= $defaultInter === (string) $tr['id'] ? 'selected' : '' ?>><?= e((string) $tr['name']) ?> (<?= e((string) $tr['rate']) ?>%)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <div class="item-sec" id="inventorySec">
        <label class="item-check-title"><input type="checkbox" name="track_inventory" value="1" <?= $trackOn ? 'checked' : '' ?> data-toggle="#inventoryBlock"> Track Inventory for this item</label>
        <p class="item-hint">You cannot enable/disable inventory tracking once you've created transactions for this item.</p>
        <div id="inventoryBlock" class="<?= $trackOn ? '' : 'item-hidden' ?>">
            <div class="item-2">
                <div class="item-row">
                    <label class="item-label req">Inventory Account*</label>
                    <select class="item-select" name="inventory_account">
                        <option value="">Select an account</option>
                        <?php foreach ($inventoryAccounts as $a): ?>
                            <option <?= product_form_val('inventory_account') === $a ? 'selected' : '' ?>><?= e($a) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="item-row">
                    <label class="item-label req">Inventory Valuation Method*</label>
                    <select class="item-select" name="inventory_valuation">
                        <option value="fifo" <?= product_form_val('inventory_valuation', 'fifo') === 'fifo' ? 'selected' : '' ?>>FIFO (First In, First Out)</option>
                        <option value="wac" <?= product_form_val('inventory_valuation') === 'wac' ? 'selected' : '' ?>>Weighted Average</option>
                    </select>
                </div>
            </div>
            <div class="item-2">
                <div class="item-row">
                    <label class="item-label">Reorder Point</label>
                    <input class="item-input" type="number" min="0" name="reorder_point" value="<?= e(product_form_val('reorder_point', product_form_val('low_stock_threshold', '5'))) ?>">
                </div>
                <?php if (!$isEdit): ?>
                <div class="item-row single-only">
                    <label class="item-label">Opening Stock</label>
                    <input class="item-input" type="number" min="0" name="initial_stock" value="<?= e(product_form_val('initial_stock', '0')) ?>">
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="item-sec">
        <div class="item-sec-title">Cancellation and Returns</div>
        <label class="item-label">Returnable Item</label>
        <div class="item-radio">
            <label><input type="radio" name="returnable" value="1" <?= $returnable ? 'checked' : '' ?>> Yes</label>
            <label><input type="radio" name="returnable" value="0" <?= !$returnable ? 'checked' : '' ?>> No</label>
        </div>
    </div>

    <div class="item-sec">
        <div class="item-sec-title">Fulfilment Details</div>
        <div class="item-2">
            <div class="item-row">
                <label class="item-label">Dimensions</label>
                <div class="item-dims">
                    <input class="item-input" type="number" step="0.01" min="0" name="dim_length" value="<?= e(product_form_val('dim_length')) ?>" placeholder="L">
                    <span>×</span>
                    <input class="item-input" type="number" step="0.01" min="0" name="dim_width" value="<?= e(product_form_val('dim_width')) ?>" placeholder="W">
                    <span>×</span>
                    <input class="item-input" type="number" step="0.01" min="0" name="dim_height" value="<?= e(product_form_val('dim_height')) ?>" placeholder="H">
                    <select class="item-select" name="dim_unit">
                        <?php foreach (['cm', 'mm', 'in', 'm', 'ft'] as $u): ?>
                            <option <?= product_form_val('dim_unit', 'cm') === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="item-field-hint">(Length × Width × Height)</div>
            </div>
            <div class="item-row">
                <label class="item-label">Weight</label>
                <div class="item-weight">
                    <input class="item-input" type="number" step="0.001" min="0" name="weight" value="<?= e(product_form_val('weight')) ?>">
                    <select class="item-select" name="weight_unit">
                        <?php foreach (['kg', 'g', 'lb', 'oz'] as $u): ?>
                            <option <?= product_form_val('weight_unit', 'kg') === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="item-card" style="margin-top:16px;border:1px solid #e2e8f0;border-radius:10px;padding:16px 20px;background:#f8fafc;">
        <div style="font-weight:700;font-size:14px;color:#0f172a;margin-bottom:8px;display:flex;align-items:center;gap:6px;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
            <span>Online Store Visibility</span>
        </div>

        <!-- Show on Store Toggle -->
        <label style="display:flex;align-items:flex-start;gap:12px;cursor:pointer;user-select:none;margin-bottom:12px;padding-bottom:12px;border-bottom:1px solid #e2e8f0;">
            <input type="checkbox" name="show_on_store" value="1" <?= $showOnStoreChecked ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:2px;accent-color:#2563eb;cursor:pointer;">
            <div style="flex:1;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span style="font-weight:700;font-size:14px;color:#0f172a;">Show on Store</span>
                    <span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:12px;background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;">Default: Active</span>
                </div>
                <div style="font-size:12px;color:#64748b;margin-top:2px;">Display and make this product available to buy on your customer-facing online store. (Checked by default for new products).</div>
            </div>
        </label>
        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;user-select:none;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #e2e8f0;">
            <input type="checkbox" name="is_trending" value="1" <?= !empty(product_form_val('is_trending')) ? 'checked' : '' ?> style="width:18px;height:18px;margin-top:2px;accent-color:#083d30;cursor:pointer;">
            <div>
                <div style="font-weight:600;font-size:13.5px;color:#0f172a;">Show in "Top Trending Items" section</div>
                <div style="font-size:12px;color:#64748b;margin-top:2px;">Feature this product in the highlighted Top Trending section on your online store home page.</div>
            </div>
        </label>

        <?php
        if (!function_exists('get_storefront_submenus')) {
            require_once __DIR__ . '/storefront_db.php';
        }
        $formSubmenus = get_storefront_submenus(current_business_id(), false);
        $selectedSubmenuIds = $_SERVER['REQUEST_METHOD'] === 'POST'
            ? array_map('intval', (array) ($_POST['submenu_ids'] ?? []))
            : ($isEdit && !empty($product['id']) ? get_product_submenu_ids((int) $product['id']) : []);
        $parentSubmenus = array_values(array_filter($formSubmenus, static fn($s) => empty($s['parent_id'])));
        $childSubmenusByParent = [];
        foreach ($formSubmenus as $sm) {
            if (!empty($sm['parent_id'])) {
                $childSubmenusByParent[(int) $sm['parent_id']][] = $sm;
            }
        }
        ?>
        <input type="hidden" name="submenu_ids_submitted" value="1">
        <div id="productSubmenuSection" style="position:relative;">
            <div style="margin-bottom:10px;">
                <div style="font-weight:700;font-size:13.5px;color:#0f172a;">Store Submenus (Below Search Bar)</div>
                <div style="font-size:12px;color:#64748b;">Select submenus from the dropdown to assign this product, or add/edit submenus on the right.</div>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                <!-- Multi-select Dropdown Trigger -->
                <div style="position:relative;min-width:270px;flex:1;max-width:340px;">
                    <button type="button" id="submenuDropdownBtn" onclick="toggleProductSubmenuDropdown(event)" style="width:100%;height:36px;padding:0 12px;border-radius:8px;border:1px solid #cbd5e1;background:#ffffff;color:#0f172a;font-size:13px;font-weight:600;display:flex;align-items:center;justify-content:space-between;gap:8px;cursor:pointer;">
                        <span id="submenuDropdownLabel" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Select Store Submenus...</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>

                    <!-- Dropdown Panel -->
                    <div id="submenuDropdownPanel" style="display:none;position:absolute;top:calc(100% + 4px);left:0;width:100%;min-width:320px;max-height:280px;overflow-y:auto;background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;box-shadow:0 12px 28px rgba(15,23,42,0.14);z-index:50;padding:6px;">
                        <div id="productSubmenusBox"></div>
                    </div>
                </div>

                <!-- Aligned Add / Edit Submenu Controls -->
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                    <input type="hidden" id="quickSubmenuEditId" value="0">
                    <input type="text" id="quickSubmenuName" class="item-input" placeholder="New submenu name..." style="width:170px;padding:6px 10px;font-size:12.5px;height:36px;margin:0;">
                    <select id="quickSubmenuParent" class="item-select" style="width:155px;padding:4px 8px;font-size:12.5px;height:36px;margin:0;">
                        <option value="">Top-level menu</option>
                    </select>
                    <button type="button" id="quickAddSubmenuBtn" onclick="quickSaveProductSubmenu()" style="height:36px;padding:0 13px;border-radius:8px;border:1px solid #2563eb;background:#eff6ff;color:#2563eb;font-size:12.5px;font-weight:700;cursor:pointer;white-space:nowrap;">+ Add Submenu</button>
                    <button type="button" id="quickCancelSubmenuBtn" onclick="resetQuickSubmenuForm()" style="display:none;height:36px;padding:0 11px;border-radius:8px;border:1px solid #cbd5e1;background:#ffffff;color:#475569;font-size:12.5px;font-weight:600;cursor:pointer;">Cancel</button>
                </div>
            </div>

            <!-- Selected Submenus Summary Chips -->
            <div id="selectedSubmenusChips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;"></div>
        </div>
        <script>
        (function () {
            const API_URL = <?= json_encode(asset('api/store_submenus.php')) ?>;
            let FORM_SUBMENUS = <?= json_encode($formSubmenus, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            const SELECTED_SUBMENU_IDS = new Set(<?= json_encode(array_values($selectedSubmenuIds)) ?>.map(Number));

            function esc(str) {
                return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }

            function getCsrf() {
                return document.querySelector('input[name="csrf_token"]')?.value || '';
            }

            window.toggleProductSubmenuDropdown = function (ev) {
                if (ev) ev.stopPropagation();
                const panel = document.getElementById('submenuDropdownPanel');
                if (!panel) return;
                panel.style.display = panel.style.display === 'block' ? 'none' : 'block';
            };

            document.addEventListener('click', function (ev) {
                const sec = document.getElementById('productSubmenuSection');
                const panel = document.getElementById('submenuDropdownPanel');
                if (panel && sec && !sec.contains(ev.target)) {
                    panel.style.display = 'none';
                }
            });

            function renderParentDropdown() {
                const sel = document.getElementById('quickSubmenuParent');
                if (!sel) return;
                const editId = parseInt(document.getElementById('quickSubmenuEditId').value || '0', 10);
                const cur = sel.value;
                const tops = FORM_SUBMENUS.filter(s => !s.parent_id && parseInt(s.id, 10) !== editId);
                sel.innerHTML = '<option value="">Top-level menu</option>' +
                    tops.map(t => `<option value="${t.id}">Under: ${esc(t.name)}</option>`).join('');
                if (cur && tops.some(t => String(t.id) === String(cur))) {
                    sel.value = cur;
                }
            }

            function renderSelectedChips(ordered) {
                const chipsEl = document.getElementById('selectedSubmenusChips');
                const lblEl = document.getElementById('submenuDropdownLabel');
                if (!chipsEl || !lblEl) return;

                const selectedItems = ordered.filter(({ item }) => SELECTED_SUBMENU_IDS.has(parseInt(item.id, 10)));
                lblEl.textContent = selectedItems.length > 0
                    ? `${selectedItems.length} submenu${selectedItems.length === 1 ? '' : 's'} selected`
                    : 'Select Store Submenus...';

                chipsEl.innerHTML = selectedItems.map(({ item, parentName }) => {
                    const id = parseInt(item.id, 10);
                    const txt = parentName ? `${esc(parentName)} \u203A ${esc(item.name)}` : esc(item.name);
                    return `<span style="display:inline-flex;align-items:center;gap:6px;padding:4px 9px;border-radius:999px;background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;font-size:12px;font-weight:600;">
                        <span>${txt}</span>
                        <button type="button" onclick="onToggleProductSubmenu(${id}, false)" style="border:0;background:none;color:#1d4ed8;font-weight:700;font-size:13px;line-height:1;cursor:pointer;padding:0;">&times;</button>
                    </span>`;
                }).join('');
            }

            function renderSubmenuPills() {
                const box = document.getElementById('productSubmenusBox');
                if (!box) return;
                renderParentDropdown();

                if (!FORM_SUBMENUS || FORM_SUBMENUS.length === 0) {
                    box.innerHTML = '<div style="padding:12px;text-align:center;font-size:12.5px;color:#94a3b8;">No submenus created yet. Add one on the right.</div>';
                    renderSelectedChips([]);
                    return;
                }

                const parents = FORM_SUBMENUS.filter(s => !s.parent_id);
                const childMap = {};
                FORM_SUBMENUS.filter(s => s.parent_id).forEach(c => {
                    const pid = String(c.parent_id);
                    if (!childMap[pid]) childMap[pid] = [];
                    childMap[pid].push(c);
                });

                const ordered = [];
                parents.forEach(p => {
                    ordered.push({ item: p, parentName: '' });
                    (childMap[String(p.id)] || []).forEach(ch => {
                        ordered.push({ item: ch, parentName: p.name });
                    });
                });

                box.innerHTML = ordered.map(({ item, parentName }) => {
                    const id = parseInt(item.id, 10);
                    const checked = SELECTED_SUBMENU_IDS.has(id);
                    const isChild = parentName !== '';
                    return `<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 10px;padding-left:${isChild ? '24px' : '10px'};border-radius:7px;background:${checked ? '#eff6ff' : 'transparent'};margin-bottom:2px;">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;flex:1;min-width:0;margin:0;font-size:13px;font-weight:${isChild ? '500' : '600'};color:${isChild ? '#475569' : '#0f172a'};">
                            <input type="checkbox" name="submenu_ids[]" value="${id}" ${checked ? 'checked' : ''} onchange="onToggleProductSubmenu(${id}, this.checked)" style="accent-color:#2563eb;cursor:pointer;flex-shrink:0;">
                            <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${isChild ? '\u21B3 ' : ''}${esc(item.name)}</span>
                        </label>
                        <div style="display:flex;align-items:center;gap:4px;flex-shrink:0;">
                            <button type="button" onclick="event.stopPropagation();editProductSubmenu(${id})" title="Edit submenu" style="border:1px solid #e2e8f0;background:#ffffff;color:#475569;cursor:pointer;padding:2px 6px;border-radius:5px;font-size:11.5px;line-height:1.2;">&#9998;</button>
                            <button type="button" onclick="event.stopPropagation();deleteProductSubmenu(${id})" title="Delete submenu" style="border:1px solid #fecaca;background:#ffffff;color:#dc2626;cursor:pointer;padding:2px 6px;border-radius:5px;font-size:12px;line-height:1.2;font-weight:700;">&times;</button>
                        </div>
                    </div>`;
                }).join('');

                renderSelectedChips(ordered);
            }

            window.onToggleProductSubmenu = function (id, checked) {
                if (checked) {
                    SELECTED_SUBMENU_IDS.add(id);
                } else {
                    SELECTED_SUBMENU_IDS.delete(id);
                }
                renderSubmenuPills();
            };

            window.editProductSubmenu = function (id) {
                const item = FORM_SUBMENUS.find(s => parseInt(s.id, 10) === parseInt(id, 10));
                if (!item) return;
                document.getElementById('quickSubmenuEditId').value = String(item.id);
                renderParentDropdown();
                document.getElementById('quickSubmenuName').value = item.name || '';
                document.getElementById('quickSubmenuParent').value = item.parent_id ? String(item.parent_id) : '';
                document.getElementById('quickAddSubmenuBtn').textContent = 'Save Submenu';
                document.getElementById('quickCancelSubmenuBtn').style.display = 'inline-block';
                document.getElementById('quickSubmenuName').focus();
            };

            window.resetQuickSubmenuForm = function () {
                document.getElementById('quickSubmenuEditId').value = '0';
                document.getElementById('quickSubmenuName').value = '';
                document.getElementById('quickSubmenuParent').value = '';
                document.getElementById('quickAddSubmenuBtn').textContent = '+ Add Submenu';
                document.getElementById('quickCancelSubmenuBtn').style.display = 'none';
                renderParentDropdown();
            };

            window.quickSaveProductSubmenu = async function () {
                const inp = document.getElementById('quickSubmenuName');
                const name = (inp ? inp.value : '').trim();
                if (!name) return;
                const editId = parseInt(document.getElementById('quickSubmenuEditId').value || '0', 10);
                const parentId = document.getElementById('quickSubmenuParent').value || '';
                const fd = new FormData();
                fd.append('csrf_token', getCsrf());
                fd.append('action', 'save');
                fd.append('id', String(editId));
                fd.append('name', name);
                fd.append('parent_id', parentId);
                fd.append('is_active', '1');
                try {
                    const res = await fetch(API_URL, { method: 'POST', body: fd });
                    const data = await res.json();
                    if (data.success && data.id) {
                        FORM_SUBMENUS = data.submenus || [];
                        if (editId === 0) {
                            SELECTED_SUBMENU_IDS.add(parseInt(data.id, 10));
                        }
                        resetQuickSubmenuForm();
                        renderSubmenuPills();
                    } else {
                        alert(data.error || 'Could not save submenu');
                    }
                } catch (e) {
                    alert('Network error saving submenu.');
                }
            };

            window.deleteProductSubmenu = async function (id) {
                if (!confirm('Delete this submenu?')) return;
                const fd = new FormData();
                fd.append('csrf_token', getCsrf());
                fd.append('action', 'delete');
                fd.append('id', String(id));
                try {
                    const res = await fetch(API_URL, { method: 'POST', body: fd });
                    const data = await res.json();
                    if (data.success) {
                        FORM_SUBMENUS = data.submenus || [];
                        SELECTED_SUBMENU_IDS.delete(parseInt(id, 10));
                        if (parseInt(document.getElementById('quickSubmenuEditId').value || '0', 10) === parseInt(id, 10)) {
                            resetQuickSubmenuForm();
                        }
                        renderSubmenuPills();
                    }
                } catch (e) {
                    alert('Network error deleting submenu.');
                }
            };

            renderSubmenuPills();
        })();
        </script>
    </div>

    <div class="item-row" style="max-width:280px;margin-top:12px">
        <label class="item-label">Status</label>
        <select class="item-select" name="status">
            <option value="active" <?= product_form_val('status', 'active') === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= product_form_val('status') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
    </div>

    <div class="item-actions">
        <button class="item-save" type="submit">Save</button>
        <a class="item-cancel" href="<?= asset('products.php') ?>">Cancel</a>
    </div>
</div>

<script>
(function () {
    var sheet = document.getElementById('itemSheet');
    var attrNames = <?= json_encode($variantAttrNames) ?>;

    function preview(input, box) {
        input.addEventListener('change', function () {
            var f = this.files && this.files[0];
            if (!f) return;
            var url = URL.createObjectURL(f);
            var img = box.querySelector('img');
            if (!img) { img = document.createElement('img'); box.prepend(img); }
            img.src = url;
            var btn = box.querySelector('.item-drop-btn');
            if (btn) btn.style.display = 'none';
        });
    }
    document.querySelectorAll('.item-drop').forEach(function (box) {
        var input = box.querySelector('input[type=file]');
        if (input) preview(input, box);
    });
    document.querySelectorAll('[data-toggle]').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var el = document.querySelector(this.getAttribute('data-toggle'));
            if (el) el.classList.toggle('item-hidden', !this.checked);
        });
    });

    // Item type toggle (Single Item / Contains Variants)
    function setItemType(type) {
        var isVar = (type === 'variants');
        document.querySelectorAll('.item-tog').forEach(function (b) {
            b.classList.toggle('on', b.getAttribute('data-item-type') === type);
        });
        var typeInput = document.getElementById('item_type');
        if (typeInput) typeInput.value = isVar ? 'variants' : 'single';
        if (sheet) {
            sheet.classList.toggle('item-type-variants', isVar);
        }
        document.querySelectorAll('.variants-only').forEach(function (el) {
            el.style.display = isVar ? '' : 'none';
        });
        document.querySelectorAll('.single-only').forEach(function (el) {
            el.style.display = isVar ? 'none' : '';
        });
        if (isVar) {
            rebuildVariantMatrix();
        }
    }

    document.querySelectorAll('.item-tog').forEach(function (btn) {
        btn.addEventListener('click', function () {
            setItemType(this.getAttribute('data-item-type'));
        });
    });

    // Initialize toggle state immediately
    var initialType = document.getElementById('item_type') ? document.getElementById('item_type').value : 'single';
    setItemType(initialType || 'single');

    document.querySelectorAll('input[name=item_kind]').forEach(function (r) {
        r.addEventListener('change', function () {
            var service = this.value === 'service';
            var inv = document.getElementById('inventorySec');
            if (inv) inv.classList.toggle('item-hidden', service);
            if (service) {
                var cb = document.querySelector('input[name=track_inventory]');
                if (cb) { cb.checked = false; document.getElementById('inventoryBlock').classList.add('item-hidden'); }
            }
        });
    });

    // Identifiers
    var addIdentBtn = document.getElementById('addIdent');
    if (addIdentBtn) {
        addIdentBtn.addEventListener('click', function () {
            var wrap = document.getElementById('identWrap');
            var row = document.createElement('div');
            row.className = 'item-ident';
            row.innerHTML = '<input class="item-input" type="text" name="identifiers[]" placeholder="UPC / EAN / ISBN"><button type="button" class="ident-remove" aria-label="Remove">&times;</button>';
            wrap.appendChild(row);
        });
    }
    var identWrap = document.getElementById('identWrap');
    if (identWrap) {
        identWrap.addEventListener('click', function (e) {
            if (e.target.classList.contains('ident-remove')) e.target.parentElement.remove();
        });
    }

    // === VARIANT ATTRIBUTES & LIVE COMBINATIONS ===

    // Rebuild variant matrix combinations
    function rebuildVariantMatrix() {
        var tableWrap = document.getElementById('variantTableWrap');
        var tbody = document.getElementById('variantTableBody');
        if (!tableWrap || !tbody) return;

        // Collect attributes & options from DOM
        var attrList = [];
        document.querySelectorAll('.variation-attr-row').forEach(function (row, idx) {
            var nameSel = row.querySelector('.attr-name-select');
            var attrName = nameSel ? nameSel.value.trim() : '';

            // If attrName is empty or placeholder, resolve intelligently
            if (!attrName && nameSel && nameSel.selectedIndex >= 0) {
                var optText = nameSel.options[nameSel.selectedIndex].text.trim();
                if (optText && !optText.toLowerCase().startsWith('select')) {
                    attrName = optText.replace(/^eg:\s*/i, '').trim();
                    if (attrName) {
                        attrName = attrName.charAt(0).toUpperCase() + attrName.slice(1);
                    }
                }
            }
            if (!attrName) {
                attrName = (idx === 0) ? 'Color' : ('Attribute ' + (idx + 1));
            }

            var chips = row.querySelectorAll('.tag-chip');
            var opts = [];
            chips.forEach(function (chip) {
                var txt = chip.firstChild.textContent.trim();
                if (txt) opts.push(txt);
            });
            if (opts.length > 0) {
                attrList.push({ name: attrName, options: opts });
            }
        });

        if (attrList.length === 0) {
            tableWrap.style.display = 'none';
            return;
        }

        // Generate combinations
        var combos = [{}];
        attrList.forEach(function (attr) {
            var nextCombos = [];
            combos.forEach(function (c) {
                attr.options.forEach(function (opt) {
                    var newC = Object.assign({}, c);
                    newC[attr.name] = opt;
                    nextCombos.push(newC);
                });
            });
            combos = nextCombos;
        });

        if (combos.length === 0) {
            tableWrap.style.display = 'none';
            return;
        }

        tableWrap.style.display = 'block';

        // Remember existing inputs in table by combo JSON key or variant name
        var existingData = {};
        tbody.querySelectorAll('tr').forEach(function (tr) {
            var key = tr.getAttribute('data-combo');
            var nameCell = tr.querySelector('.variant-name-cell');
            var varName = nameCell ? nameCell.textContent.trim() : '';
            var skuInp = tr.querySelector('input[name^="variant_sku"]');
            var vskuInp = tr.querySelector('input[name^="variant_video_sku"]');
            var spInp = tr.querySelector('input[name^="variant_selling_price"]');
            var cpInp = tr.querySelector('input[name^="variant_cost_price"]');
            var stInp = tr.querySelector('input[name^="variant_stock"]');
            var existImgInp = tr.querySelector('.variant-existing-img');
            var removeImgInp = tr.querySelector('.variant-remove-img');
            var imgPreview = tr.querySelector('.variant-img-preview img');

            var rowData = {
                sku: skuInp ? skuInp.value : '',
                video_sku: vskuInp ? vskuInp.value : '',
                selling_price: spInp ? spInp.value : '',
                cost_price: cpInp ? cpInp.value : '',
                stock: stInp ? stInp.value : '',
                existingImg: existImgInp ? existImgInp.value : '',
                removeImg: removeImgInp ? removeImgInp.value : '0',
                previewSrc: imgPreview ? imgPreview.src : ''
            };
            if (key) existingData[key] = rowData;
            if (varName) existingData['name:' + varName] = rowData;
        });

        tbody.innerHTML = '';
        var parentSku = (document.getElementById('sku') ? document.getElementById('sku').value.trim() : '') || 'SKU';
        var imgPlaceholderSvg = '<svg width="18" height="18" fill="none" stroke="#94a3b8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>';

        function getCommonColorCode(name) {
            if (!name) return '';
            var map = {
                'maroon': 'MRN', 'black': 'BLK', 'bottle green': 'BGR', 'bottlegreen': 'BGR',
                'red': 'RED', 'blue': 'BLU', 'navy': 'NVY', 'navy blue': 'NVY',
                'white': 'WHT', 'pink': 'PNK', 'yellow': 'YEL', 'green': 'GRN',
                'mustard': 'MSTD', 'peach': 'PCH', 'olive': 'OLV', 'teal': 'TEL',
                'grey': 'GRY', 'gray': 'GRY', 'orange': 'ORG', 'purple': 'PRP',
                'lavender': 'LAV', 'beige': 'BGE', 'brown': 'BRN', 'rust': 'RST',
                'wine': 'WIN', 'magenta': 'MAG', 'cyan': 'CYN'
            };
            var lower = name.toLowerCase().trim();
            if (map[lower]) return map[lower];
            var clean = lower.replace(/[^a-z0-9]/g, '');
            if (clean.length <= 4) return clean.toUpperCase();
            var consonants = clean.charAt(0) + clean.slice(1).replace(/[aeiou]/g, '');
            return (consonants.length >= 3 ? consonants.slice(0, 4) : clean.slice(0, 3)).toUpperCase();
        }

        combos.forEach(function (combo, i) {
            var comboKey = JSON.stringify(combo);
            var varName = Object.values(combo).join(' / ');
            var prev = existingData[comboKey] || existingData['name:' + varName] || {};

            var skuVal = prev.sku !== undefined ? prev.sku : '';
            var vskuVal = prev.video_sku !== undefined ? prev.video_sku : '';
            var spVal = prev.selling_price !== undefined ? prev.selling_price : '';
            var cpVal = prev.cost_price !== undefined ? prev.cost_price : '';
            var stVal = prev.stock !== undefined ? prev.stock : '';
            var existingImgVal = prev.existingImg || '';
            var removeImgVal = prev.removeImg || '0';
            var previewSrcVal = prev.previewSrc || '';

            // Derive 3-tier convention values
            var colorVal = '';
            var sizeVal = '';
            Object.keys(combo).forEach(function(k) {
                var kl = k.toLowerCase().trim();
                if (['color', 'colour', 'shade', 'rang'].indexOf(kl) !== -1) colorVal = combo[k].trim();
                if (['size', 'sizes'].indexOf(kl) !== -1) sizeVal = combo[k].trim();
            });
            var colorCode = colorVal ? getCommonColorCode(colorVal) : '';
            var autoVideoSku = (parentSku && colorCode) ? (parentSku + '-' + colorCode) : (parentSku ? parentSku + '-VID' : '');
            var autoSku = (parentSku && colorCode && sizeVal) ? (parentSku + '-' + colorCode + '-' + sizeVal.toUpperCase().replace(/\s+/g, '')) : (parentSku + '-V' + (i+1));

            var hasImg = (previewSrcVal !== '' && removeImgVal !== '1');
            var previewInner = hasImg ? '<img src="' + previewSrcVal + '" alt="Variant">' : imgPlaceholderSvg;
            var delBtnHtml = hasImg ? '<button type="button" class="variant-img-del-btn" title="Remove image">&times;</button>' : '';

            var tr = document.createElement('tr');
            tr.setAttribute('data-combo', comboKey);
            tr.innerHTML =
                '<td class="variant-img-cell">' +
                    '<div class="variant-img-picker">' +
                        '<label class="variant-img-label" title="Upload variant image">' +
                            '<input type="file" name="variant_image[' + i + ']" class="variant-img-input" accept="image/jpeg,image/png,image/webp,image/jpg" style="display:none;">' +
                            '<div class="variant-img-preview' + (hasImg ? ' has-img' : '') + '">' +
                                previewInner +
                            '</div>' +
                        '</label>' +
                        '<input type="hidden" name="variant_image_existing[' + i + ']" class="variant-existing-img" value="' + (hasImg ? existingImgVal : '') + '">' +
                        '<input type="hidden" name="variant_image_remove[' + i + ']" class="variant-remove-img" value="' + removeImgVal + '">' +
                        delBtnHtml +
                    '</div>' +
                '</td>' +
                '<td class="variant-name-cell">' + varName + '</td>' +
                '<td><input type="text" name="variant_video_sku[' + i + ']" value="' + vskuVal + '" placeholder="' + autoVideoSku + '" style="text-transform:uppercase" title="Video/OCR lookup SKU"></td>' +
                '<td><input type="text" name="variant_sku[' + i + ']" value="' + skuVal + '" placeholder="' + autoSku + '" style="text-transform:uppercase"></td>' +
                '<td><input type="number" step="0.01" min="0" name="variant_selling_price[' + i + ']" value="' + spVal + '" placeholder="0.00"></td>' +
                '<td><input type="number" step="0.01" min="0" name="variant_cost_price[' + i + ']" value="' + cpVal + '" placeholder="0.00"></td>' +
                '<td><input type="number" min="0" name="variant_stock[' + i + ']" value="' + stVal + '" placeholder="0"></td>';
            tbody.appendChild(tr);
            attachVariantImgHandler(tr);
        });
    }

    var imgPlaceholderSvg = '<svg width="18" height="18" fill="none" stroke="#94a3b8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>';

    function attachVariantImgHandler(row) {
        var fileInp = row.querySelector('.variant-img-input');
        var preview = row.querySelector('.variant-img-preview');
        var picker = row.querySelector('.variant-img-picker');
        var removeInp = row.querySelector('.variant-remove-img');
        var existingInp = row.querySelector('.variant-existing-img');

        function setupDeleteBtn(btn) {
            btn.addEventListener('click', function (ev) {
                ev.preventDefault();
                ev.stopPropagation();
                if (fileInp) fileInp.value = '';
                if (existingInp) existingInp.value = '';
                if (removeInp) removeInp.value = '1';
                preview.innerHTML = imgPlaceholderSvg;
                preview.classList.remove('has-img');
                btn.remove();
            });
        }

        if (fileInp && preview) {
            fileInp.addEventListener('change', function () {
                if (this.files && this.files[0]) {
                    var reader = new FileReader();
                    reader.onload = function (e) {
                        preview.innerHTML = '<img src="' + e.target.result + '" alt="Variant">';
                        preview.classList.add('has-img');
                        if (removeInp) removeInp.value = '0';

                        var oldDel = picker.querySelector('.variant-img-del-btn');
                        if (!oldDel) {
                            var delBtn = document.createElement('button');
                            delBtn.type = 'button';
                            delBtn.className = 'variant-img-del-btn';
                            delBtn.title = 'Remove image';
                            delBtn.innerHTML = '&times;';
                            setupDeleteBtn(delBtn);
                            picker.appendChild(delBtn);
                        }
                    };
                    reader.readAsDataURL(this.files[0]);
                }
            });
        }

        var existingDel = row.querySelector('.variant-img-del-btn');
        if (existingDel) {
            setupDeleteBtn(existingDel);
        }
    }

    // Sync tag chips to the hidden input
    function syncTags(tagWrap) {
        var hidden = tagWrap.parentElement.querySelector('.attr-options-hidden');
        if (!hidden) return;
        var tags = [];
        tagWrap.querySelectorAll('.tag-chip').forEach(function (chip) {
            var text = chip.firstChild.textContent.trim();
            if (text) tags.push(text);
        });
        hidden.value = tags.join(',');
        rebuildVariantMatrix();
    }

    // Add a tag chip
    function addTag(tagWrap, value) {
        value = value.trim();
        if (!value) return;
        // Check duplicate
        var existing = [];
        tagWrap.querySelectorAll('.tag-chip').forEach(function (chip) {
            existing.push(chip.firstChild.textContent.trim().toLowerCase());
        });
        if (existing.indexOf(value.toLowerCase()) >= 0) return;

        var chip = document.createElement('span');
        chip.className = 'tag-chip';
        chip.textContent = value;
        var removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'tag-remove';
        removeBtn.innerHTML = '&times;';
        removeBtn.addEventListener('click', function () {
            chip.remove();
            syncTags(tagWrap);
        });
        chip.appendChild(removeBtn);

        var input = tagWrap.querySelector('.tag-input-field');
        tagWrap.insertBefore(chip, input);
        syncTags(tagWrap);
    }

    // Setup tag input behavior for a wrap
    function setupTagInput(tagWrap) {
        var input = tagWrap.querySelector('.tag-input-field');
        if (!input) return;

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ',') {
                e.preventDefault();
                addTag(tagWrap, this.value);
                this.value = '';
            }
            if (e.key === 'Backspace' && this.value === '') {
                var chips = tagWrap.querySelectorAll('.tag-chip');
                if (chips.length > 0) {
                    chips[chips.length - 1].remove();
                    syncTags(tagWrap);
                }
            }
        });

        input.addEventListener('blur', function () {
            if (this.value.trim()) {
                addTag(tagWrap, this.value);
                this.value = '';
            }
        });

        // Handle click on existing remove buttons (server-rendered)
        tagWrap.querySelectorAll('.tag-remove').forEach(function (btn) {
            btn.addEventListener('click', function () {
                this.parentElement.remove();
                syncTags(tagWrap);
            });
        });

        // Click on wrap focuses input
        tagWrap.addEventListener('click', function () {
            input.focus();
        });
    }

    // Initialize existing tag inputs & variant image handlers
    document.querySelectorAll('.tag-input-wrap').forEach(setupTagInput);
    document.querySelectorAll('#variantTableBody tr').forEach(attachVariantImgHandler);

    // Rebuild matrix when attribute name changes
    var attrsWrapEl = document.getElementById('attrsWrap');
    if (attrsWrapEl) {
        attrsWrapEl.addEventListener('change', function (e) {
            if (e.target.classList.contains('attr-name-select')) {
                rebuildVariantMatrix();
            }
        });
    }

    // Get next attribute index
    function getNextAttrIndex() {
        var rows = document.querySelectorAll('.variation-attr-row');
        var max = -1;
        rows.forEach(function (r) {
            var idx = parseInt(r.getAttribute('data-attr-index'), 10);
            if (idx > max) max = idx;
        });
        return max + 1;
    }

    // Build attribute name dropdown options HTML
    function buildAttrOptions(selectedVal) {
        var html = '<option value="">Select attribute</option>';
        attrNames.forEach(function (name) {
            var sel = (selectedVal && selectedVal.toLowerCase() === name.toLowerCase()) ? ' selected' : '';
            html += '<option value="' + name + '"' + sel + '>' + name + '</option>';
        });
        return html;
    }

    // Add more attributes
    var addAttrBtn = document.getElementById('addAttrBtn');
    if (addAttrBtn) {
        addAttrBtn.addEventListener('click', function () {
            var idx = getNextAttrIndex();
            // Determine next unused default attribute name
            var usedNames = [];
            document.querySelectorAll('.variation-attr-row .attr-name-select').forEach(function(s) {
                if (s.value) usedNames.push(s.value.toLowerCase());
            });
            var nextDefault = attrNames.find(function(n) { return usedNames.indexOf(n.toLowerCase()) === -1; }) || '';

            var row = document.createElement('div');
            row.className = 'variation-attr-row';
            row.setAttribute('data-attr-index', idx);
            row.innerHTML =
                '<div>' +
                    '<label class="item-label req">Attribute*</label>' +
                    '<select class="item-select attr-name-select" name="attr_name[' + idx + ']">' +
                        buildAttrOptions(nextDefault) +
                    '</select>' +
                '</div>' +
                '<div>' +
                    '<label class="item-label req">Options*</label>' +
                    '<input type="hidden" name="attr_options[' + idx + ']" class="attr-options-hidden" value="">' +
                    '<div class="tag-input-wrap" data-attr="' + idx + '">' +
                        '<input type="text" class="tag-input-field" placeholder="Type and press Enter">' +
                    '</div>' +
                '</div>' +
                '<button type="button" class="attr-remove-btn" title="Remove attribute">&times;</button>';
            document.getElementById('attrsWrap').appendChild(row);
            setupTagInput(row.querySelector('.tag-input-wrap'));
            rebuildVariantMatrix();
        });
    }

    // Remove attribute row (event delegation)
    var attrsWrap = document.getElementById('attrsWrap');
    if (attrsWrap) {
        attrsWrap.addEventListener('click', function (e) {
            if (e.target.classList.contains('attr-remove-btn')) {
                var rows = document.querySelectorAll('.variation-attr-row');
                if (rows.length > 1) {
                    e.target.closest('.variation-attr-row').remove();
                    rebuildVariantMatrix();
                }
            }
        });
    }

    // === CUSTOM COMBOBOX FOR BRAND & MANUFACTURER ===
    function setupCombobox(wrap) {
        var input = wrap.querySelector('.combobox-input');
        var btn = wrap.querySelector('.combobox-toggle-btn');
        var dropdown = wrap.querySelector('.combobox-dropdown');
        var list = wrap.querySelector('.combobox-items-list');
        var addAction = wrap.querySelector('.combobox-add-action');
        var typedValEl = wrap.querySelector('.combobox-typed-val');
        var kind = wrap.getAttribute('data-kind') || 'brand';

        function showDropdown() {
            document.querySelectorAll('.combobox-dropdown').forEach(function (d) {
                if (d !== dropdown) d.style.display = 'none';
            });
            filterItems();
            dropdown.style.display = 'block';
        }

        function hideDropdown() {
            dropdown.style.display = 'none';
        }

        function filterItems() {
            var q = input.value.trim().toLowerCase();
            var items = list.querySelectorAll('.combobox-item');
            var matched = 0;
            var exactMatch = false;

            items.forEach(function (it) {
                var val = (it.getAttribute('data-value') || '').toLowerCase();
                if (!q || val.indexOf(q) >= 0) {
                    it.style.display = 'flex';
                    matched++;
                    if (val === q) exactMatch = true;
                } else {
                    it.style.display = 'none';
                }
            });

            var emptyEl = list.querySelector('.combobox-empty');
            if (emptyEl) {
                emptyEl.style.display = (matched === 0 && !exactMatch) ? 'block' : 'none';
            }

            if (q && !exactMatch) {
                if (typedValEl) typedValEl.textContent = input.value.trim();
                if (addAction) addAction.style.display = 'block';
            } else {
                if (addAction) addAction.style.display = 'none';
            }
        }

        function selectItem(val) {
            input.value = val;
            hideDropdown();
        }

        function addNewValue(val) {
            val = val.trim();
            if (!val) return;
            selectItem(val);

            // Add item to list if not present
            var exists = false;
            list.querySelectorAll('.combobox-item').forEach(function (it) {
                if (it.getAttribute('data-value').toLowerCase() === val.toLowerCase()) exists = true;
            });
            if (!exists) {
                var emptyEl = list.querySelector('.combobox-empty');
                if (emptyEl) emptyEl.style.display = 'none';

                var newItem = document.createElement('div');
                newItem.className = 'combobox-item';
                newItem.setAttribute('data-value', val);
                newItem.textContent = val;
                list.appendChild(newItem);
            }

            // Save to DB via AJAX so it's permanently remembered
            try {
                var formData = new FormData();
                formData.append('kind', kind);
                formData.append('name', val);
                fetch('api/save_brand.php', {
                    method: 'POST',
                    body: formData
                });
            } catch (e) {}
        }

        if (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                if (dropdown.style.display === 'block') {
                    hideDropdown();
                } else {
                    showDropdown();
                }
            });
        }

        input.addEventListener('focus', function () {
            showDropdown();
        });

        input.addEventListener('input', function () {
            showDropdown();
            filterItems();
        });

        list.addEventListener('click', function (e) {
            var item = e.target.closest('.combobox-item');
            if (item) {
                selectItem(item.getAttribute('data-value'));
            }
        });

        if (addAction) {
            addAction.addEventListener('click', function () {
                addNewValue(input.value.trim());
            });
        }

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                hideDropdown();
            } else if (e.key === 'Enter') {
                if (dropdown.style.display === 'block') {
                    e.preventDefault();
                    if (input.value.trim()) {
                        addNewValue(input.value.trim());
                    }
                }
            }
        });
    }

    document.querySelectorAll('.custom-combobox-wrap').forEach(setupCombobox);

    // Click outside to close comboboxes
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.custom-combobox-wrap')) {
            document.querySelectorAll('.combobox-dropdown').forEach(function (d) {
                d.style.display = 'none';
            });
        }
    });
})();
</script>
