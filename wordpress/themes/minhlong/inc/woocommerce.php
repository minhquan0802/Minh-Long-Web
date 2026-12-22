<?php
/**
 * WooCommerce ở chế độ CATALOGUE: hiện sản phẩm + giá, KHÔNG giỏ hàng / thanh toán.
 * Khách muốn mua → gọi điện / chat Zalo.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------- Tắt mua hàng ---------- */

// Không sản phẩm nào "mua được" → WooCommerce tự ẩn nút thêm giỏ
add_filter('woocommerce_is_purchasable', '__return_false');
add_filter('woocommerce_variation_is_purchasable', '__return_false');

// Bỏ nút giỏ hàng ở danh sách và trang chi tiết
remove_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10);
remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);

// Ai vào thẳng /gio-hang, /thanh-toan, /tai-khoan → về trang sản phẩm (web không bán online, khách không cần tài khoản;
// admin đăng nhập qua /wp-admin như thường)
add_action('template_redirect', function () {
    if ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout()) || (function_exists('is_account_page') && is_account_page())) {
        wp_safe_redirect(wc_get_page_permalink('shop'));
        exit;
    }
});

// Không tải script giỏ hàng (nhẹ trang hơn)
add_action('wp_enqueue_scripts', function () {
    wp_dequeue_script('wc-cart-fragments');
}, 99);

/* ---------- Giá ---------- */

// Chưa nhập giá → "Liên hệ"
add_filter('woocommerce_empty_price_html', function () {
    return '<span class="ml-price-contact">Liên hệ</span>';
});

// Đổi ký hiệu tiền: 15.990.000đ (WooCommerce mặc định "₫" đứng sau có khoảng trắng)
add_filter('woocommerce_currency_symbol', function ($symbol, $currency) {
    return $currency === 'VND' ? 'đ' : $symbol;
}, 10, 2);

/** % giảm giá của sản phẩm (0 nếu không giảm). */
function ml_discount_percent($product)
{
    if (!$product || !$product->is_on_sale()) {
        return 0;
    }
    $regular = (float) $product->get_regular_price();
    $sale    = (float) $product->get_sale_price();
    return ($regular > 0 && $sale > 0) ? (int) round((1 - $sale / $regular) * 100) : 0;
}

// Nhãn "Giảm x%" thay cho chữ "Sale!"
add_filter('woocommerce_sale_flash', function ($html, $post, $product) {
    $pct = ml_discount_percent($product);
    return $pct ? '<span class="onsale">-' . $pct . '%</span>' : '';
}, 10, 3);

/* ---------- Trang chi tiết: khối liên hệ thay cho nút mua ---------- */

add_action('woocommerce_single_product_summary', function () {
    $hotline = ml_opt('ml_hotline');
    echo '<div class="ml-buy-box">';
    echo '<a class="ml-btn ml-btn-red ml-btn-lg" href="' . esc_attr(ml_tel($hotline)) . '">' . ml_icon('phone', 20) . '<span><strong>Gọi đặt hàng ' . esc_html($hotline) . '</strong><small>Tư vấn miễn phí, báo giá theo số lượng</small></span></a>';
    echo '<a class="ml-btn ml-btn-zalo ml-btn-lg" href="' . esc_url(ml_zalo_link()) . '" target="_blank" rel="noopener" data-ml-zalo-msg="' . esc_attr(ml_zalo_product_msg()) . '">' . ml_icon('message', 20) . '<span><strong>Chat Zalo</strong><small>Tự copy thông tin sản phẩm vào bộ nhớ tạm, dán vào Zalo để gửi</small></span></a>';
    echo '</div>';
    // Nút mua trên sàn: gọn, cùng một hàng
    $links = ml_market_links();
    if ($links) {
        $markets = ml_marketplaces();
        echo '<div class="ml-market-row">';
        foreach ($links as $key => $url) {
            $m = $markets[$key];
            echo '<a class="ml-btn ml-btn-market ml-btn-' . esc_attr($m['class']) . '" href="' . esc_url($url) . '" target="_blank" rel="nofollow sponsored noopener">' . ml_brand_icon($m['class'], 20) . '<span><span class="ml-market-prefix">Mua trên </span>' . esc_html($m['name']) . '</span></a>';
        }
        echo '</div>';
        // Lưu ý dưới nút sàn: giá / giao hàng / bảo hành theo sàn; cam kết của Minh Long chỉ khi mua trực tiếp
        $names = implode(' / ', array_map(function ($key) use ($markets) {
            return $markets[$key]['name'];
        }, array_keys($links)));
        echo '<p class="ml-market-note"><strong>Lưu ý:</strong> ' . (count($links) > 1 ? 'Các nút ' : 'Nút ') . esc_html($names) . ' dẫn đến gian hàng đối tác trên sàn (giá, giao hàng và bảo hành áp dụng theo chính sách của sàn). Các cam kết bên dưới áp dụng khi mua trực tiếp tại Minh Long.</p>';
    }
    echo '<ul class="ml-policy">';
    echo '<li>' . ml_icon('shield', 18) . 'Hàng chính hãng, đủ hoá đơn VAT</li>';
    echo '<li>' . ml_icon('truck', 18) . 'Giao hàng, lắp đặt tận nơi</li>';
    echo '<li>' . ml_icon('wrench', 18) . 'Bảo hành, hỗ trợ kỹ thuật sau bán</li>';
    echo '</ul>';
    // Link sang trang sản phẩm trên website chính hãng (gắn khi nhập bảng giá: wp ml-gia nguon-mo-ta)
    global $product;
    $link = $product ? (string) $product->get_meta('_ml_link_hang') : '';
    if ($link !== '') {
        $host = preg_replace('/^www\./', '', (string) wp_parse_url($link, PHP_URL_HOST));
        echo '<p class="ml-link-hang">Xem thông tin chính hãng trên <a href="' . esc_url($link) . '" target="_blank" rel="noopener nofollow">' . esc_html($host) . ' ↗</a></p>';
    }
}, 30);

/**
 * Tin nhắn hỏi giá gửi qua Zalo. Zalo không cho điền sẵn tin nhắn qua link,
 * nên bấm nút Zalo sẽ copy sẵn nội dung này để khách dán vào khung chat (main.js).
 */
function ml_zalo_product_msg($product = null)
{
    $product = $product ? $product : $GLOBALS['product'];
    if (!$product) {
        return '';
    }
    $lines = array('Chào Minh Long, tôi muốn hỏi giá sản phẩm:', $product->get_name());
    if ($product->get_sku()) {
        $lines[] = 'Mã: ' . $product->get_sku();
    }
    if ((float) $product->get_price() > 0) {
        $lines[] = 'Giá trên web: ' . ml_vnd($product->get_price());
    }
    $lines[] = get_permalink($product->get_id());
    return implode("\n", $lines);
}

/* ---------- Link mua trên sàn (affiliate): Shopee, TikTok Shop ---------- */

/** Các sàn có ô nhập link: khoá meta => tên sàn, gợi ý link, class nút (cũng là tên logo trong ml_brand_icon). */
function ml_marketplaces()
{
    return array(
        '_ml_shopee_url' => array('name' => 'Shopee', 'placeholder' => 'https://s.shopee.vn/...', 'class' => 'shopee'),
        '_ml_tiktok_url' => array('name' => 'TikTok Shop', 'placeholder' => 'https://vt.tiktok.com/...', 'class' => 'tiktok'),
    );
}

/** Các sàn đã nhập link cho sản phẩm: khoá meta => link. */
function ml_market_links($product = null)
{
    $product = $product ? $product : $GLOBALS['product'];
    $links = array();
    if ($product) {
        foreach (ml_marketplaces() as $key => $m) {
            $url = (string) $product->get_meta($key);
            if ($url) {
                $links[$key] = $url;
            }
        }
    }
    return $links;
}

// Ô nhập link trong tab "Chung" khi sửa sản phẩm
add_action('woocommerce_product_options_general_product_data', function () {
    echo '<div class="options_group">';
    foreach (ml_marketplaces() as $key => $m) {
        woocommerce_wp_text_input(array(
            'id'          => $key,
            'label'       => 'Link ' . $m['name'] . ' (affiliate)',
            'placeholder' => $m['placeholder'],
            'desc_tip'    => true,
            'description' => 'Dán link affiliate ' . $m['name'] . ' của sản phẩm. Có link thì hiện nút "Mua trên ' . $m['name'] . '", để trống thì ẩn.',
            'type'        => 'url',
        ));
    }
    echo '</div>';
    // Nhãn trên thẻ sản phẩm. Lần nhập bảng giá sau lấy lại theo cột tình trạng của Excel (bảng giá quyết định).
    echo '<div class="options_group">';
    woocommerce_wp_select(array(
        'id'          => '_ml_nhan',
        'label'       => 'Nhãn',
        'options'     => array('' => 'Không nhãn', 'sap-ve' => 'Sắp về', 'ngung' => 'Ngừng kinh doanh'),
        'desc_tip'    => true,
        'description' => 'Nhãn hiện trên ảnh sản phẩm. Sản phẩm có trong bảng giá: lần nhập sau sẽ cập nhật lại theo cột tình trạng trong file Excel.',
    ));
    echo '</div>';
});

add_action('woocommerce_admin_process_product_object', function ($product) {
    foreach (ml_marketplaces() as $key => $m) {
        $url = isset($_POST[$key]) ? esc_url_raw(trim(wp_unslash($_POST[$key]))) : '';
        $product->update_meta_data($key, $url);
    }
    if (isset($_POST['_ml_nhan'])) {
        $nhan = sanitize_key(wp_unslash($_POST['_ml_nhan']));
        $product->update_meta_data('_ml_nhan', in_array($nhan, array('sap-ve', 'ngung'), true) ? $nhan : '');
    }
});

/* Trang sửa sản phẩm: chỉ dùng "Sản phẩm đơn giản" → ẩn các loại khác, ô "ảo / tải xuống",
   tab Vận chuyển và các ô kho hàng (tab Kiểm kê kho hàng chỉ còn mã SKU nên đổi tên). */
add_filter('product_type_selector', function ($loai) {
    return array_intersect_key($loai, array('simple' => 1));
});
add_filter('product_type_options', function ($o) {
    unset($o['virtual'], $o['downloadable']);
    return $o;
});
add_filter('woocommerce_product_data_tabs', function ($tabs) {
    unset($tabs['shipping']);
    if (isset($tabs['inventory'])) {
        $tabs['inventory']['label'] = 'Mã sản phẩm (SKU)';
    }
    return $tabs;
}, 20);
add_action('admin_head-post.php', 'ml_an_o_kho');
add_action('admin_head-post-new.php', 'ml_an_o_kho');
function ml_an_o_kho()
{
    if (get_current_screen() && get_current_screen()->id === 'product') {
        echo '<style>#inventory_product_data .options_group:not(:first-child), ._manage_stock_field, .stock_status_field, ._sold_individually_field, .stock_fields, ._low_stock_amount_field { display: none !important; }</style>';
    }
}

// Bỏ "Danh mục: / Từ khoá:" lặt vặt dưới khối giá, chỉ giữ mã SKU
remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40);
add_action('woocommerce_single_product_summary', function () {
    global $product;
    $sku    = $product->get_sku();
    $brands = get_the_term_list($product->get_id(), 'product_brand', '', ', ');
    echo '<p class="ml-product-meta">';
    if ($brands && !is_wp_error($brands)) {
        echo '<span>Thương hiệu: ' . wp_kses_post($brands) . '</span>';
    }
    if ($sku) {
        echo '<span>Mã: ' . esc_html($sku) . '</span>';
    }
    echo ml_nhan_html($product);
    echo '</p>';
    if ($product->get_meta('_ml_nhan') === 'ngung') {
        echo '<p class="ml-ngung-kd">Sản phẩm đã <strong>ngừng kinh doanh</strong>. Liên hệ Minh Long để được tư vấn mã thay thế tương đương.</p>';
    }
}, 6);

/**
 * Nhãn sản phẩm theo cột tình trạng trong bảng giá nhà cung cấp (gắn khi nhập bảng giá):
 * "Sắp về" (COMING SOON) · "Ngừng kinh doanh" (BÁN HẾT, BỎ MẪU).
 */
function ml_nhan_html($product)
{
    $nhan = array('sap-ve' => 'Sắp về', 'ngung' => 'Ngừng kinh doanh');
    $k    = $product ? (string) $product->get_meta('_ml_nhan') : '';
    return isset($nhan[$k]) ? '<span class="ml-nhan ml-nhan-' . esc_attr($k) . '">' . esc_html($nhan[$k]) . '</span>' : '';
}

// Tab "Mô tả sản phẩm" (bài mô tả + thông số) đứng đầu; tab thuộc tính (bảo hành, dòng sản phẩm) đứng sau
add_filter('woocommerce_product_tabs', function ($tabs) {
    if (isset($tabs['description'])) {
        $tabs['description']['title'] = 'Mô tả sản phẩm';
        $tabs['description']['priority'] = 5;
    }
    if (isset($tabs['additional_information'])) {
        $tabs['additional_information']['title'] = 'Bảo hành';
        $tabs['additional_information']['priority'] = 20;
    }
    unset($tabs['reviews']);
    return $tabs;
}, 98);

add_filter('woocommerce_output_related_products_args', function ($args) {
    $args['posts_per_page'] = 5;
    $args['columns'] = 5;
    return $args;
});

/* ---------- Danh sách sản phẩm ---------- */

// Ảnh thẻ sản phẩm giữ nguyên tỉ lệ (không cắt vuông): switch, đầu ghi… hình dài không bị mất hai đầu
add_filter('pre_option_woocommerce_thumbnail_cropping', function () {
    return 'uncropped';
});

// Ô sắp xếp: chữ tiếng Việt gọn; bỏ "theo đánh giá" (web tắt đánh giá)
add_filter('woocommerce_catalog_orderby', function () {
    return array(
        'menu_order' => 'Mặc định',
        'popularity' => 'Phổ biến nhất',
        'date'       => 'Mới nhất',
        'price'      => 'Giá: thấp → cao',
        'price-desc' => 'Giá: cao → thấp',
    );
});

// Sắp theo giá: hàng "Liên hệ" (chưa có giá) luôn xếp cuối, không chen lên đầu danh sách
add_filter('posts_clauses', function ($clauses, $q) {
    if (!is_admin() && $q->is_main_query() && strpos($clauses['orderby'], 'wc_product_meta_lookup.min_price') !== false) {
        $clauses['orderby'] = '(wc_product_meta_lookup.min_price IS NULL OR wc_product_meta_lookup.min_price = 0) ASC, ' . $clauses['orderby'];
    }
    // Đang lọc theo giá: bỏ hàng "Liên hệ" (WooCommerce lưu giá 0 nên lọt vào khoảng "< 1 triệu")
    if (!is_admin() && $q->is_main_query() && (isset($_GET['min_price']) || isset($_GET['max_price'])) && strpos($clauses['join'], 'wc_product_meta_lookup') !== false) {
        $clauses['where'] .= ' AND wc_product_meta_lookup.min_price > 0 ';
    }
    return $clauses;
}, 20, 2);

/** Khoảng giá cho bộ lọc "Theo giá" (đồng): nhãn => array(từ, đến). Dùng ?min_price=&max_price= có sẵn của WooCommerce. */
function ml_khoang_gia()
{
    return array(
        '< 1 triệu'          => array(0, 999999),
        '1 triệu - 3 triệu'  => array(1000000, 2999999),
        '3 triệu - 5 triệu'  => array(3000000, 4999999),
        '5 triệu - 8 triệu'  => array(5000000, 7999999),
        '8 triệu - 10 triệu' => array(8000000, 9999999),
        '> 10 triệu'         => array(10000000, 0),
    );
}

/** Bộ lọc dạng tích chọn: tham số URL => (taxonomy, tiêu đề, chữ "Bỏ lọc …"). */
function ml_bo_loc()
{
    return array(
        'loai'        => array('loai_camera', 'Loại camera', 'Bỏ lọc loại camera'),
        'thuong-hieu' => array('product_brand', 'Thương hiệu', 'Bỏ lọc thương hiệu'),
    );
}

/** Giá trị đang chọn của một bộ lọc: ?thuong-hieu=hikvision,imou → array("hikvision", "imou"). */
function ml_dang_chon($tham_so)
{
    if (empty($_GET[$tham_so]) || !is_string($_GET[$tham_so])) {
        return array();
    }
    $ds = array_map('sanitize_title', explode(',', wp_unslash($_GET[$tham_so])));
    return array_values(array_unique(array_filter($ds)));
}

/**
 * ID sản phẩm của trang đang xem (danh mục / thương hiệu / tìm kiếm / cửa hàng) theo các bộ lọc đang chọn,
 * bỏ qua một bộ lọc ($bo = 'gia' hoặc tham số) khi cần đếm cho chính bộ lọc đó.
 */
function ml_ids_ngu_canh($bo = '')
{
    static $nho = array();
    if (isset($nho[$bo])) {
        return $nho[$bo];
    }
    global $wpdb;
    $tax = array('relation' => 'AND', array('taxonomy' => 'product_visibility', 'field' => 'slug', 'terms' => array('exclude-from-catalog'), 'operator' => 'NOT IN'));
    $o   = get_queried_object();
    if ($o instanceof WP_Term && in_array($o->taxonomy, array('product_cat', 'product_brand'), true)) {
        $tax[] = array('taxonomy' => $o->taxonomy, 'field' => 'term_id', 'terms' => array((int) $o->term_id), 'include_children' => true);
    }
    foreach (ml_bo_loc() as $ts => $l) {
        if ($ts !== $bo && ml_dang_chon($ts)) {
            $tax[] = array('taxonomy' => $l[0], 'field' => 'slug', 'terms' => ml_dang_chon($ts));
        }
    }
    $args = array('post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1, 'no_found_rows' => true, 'tax_query' => $tax);
    if (is_search()) {
        $args['s'] = get_search_query();
    }
    $ids = array_map('intval', get_posts($args));
    if ($bo !== 'gia' && $ids && isset($_GET['min_price'])) {
        $min = (int) $_GET['min_price'];
        $max = isset($_GET['max_price']) ? (int) $_GET['max_price'] : 0;
        $ids = array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT product_id FROM {$wpdb->prefix}wc_product_meta_lookup WHERE min_price > 0 AND min_price >= %d" . ($max ? ' AND min_price <= %d' : ' AND %d = 0') . ' AND product_id IN (' . implode(',', $ids) . ')',
            $min,
            $max
        )));
    }
    return $nho[$bo] = $ids;
}

/** Số sản phẩm (có giá) trong mỗi khoảng giá, theo trang đang xem + bộ lọc khác đang chọn. */
function ml_dem_theo_gia()
{
    global $wpdb;
    $ids = ml_ids_ngu_canh('gia');
    $dem = array();
    foreach (ml_khoang_gia() as $nhan => $k) {
        $dem[$nhan] = !$ids ? 0 : (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}wc_product_meta_lookup WHERE min_price > 0 AND min_price >= %d" . ($k[1] ? ' AND min_price <= %d' : ' AND %d = 0') . ' AND product_id IN (' . implode(',', $ids) . ')',
            $k[0],
            $k[1]
        ));
    }
    return $dem;
}

/** Số sản phẩm mỗi mục của một bộ lọc (hãng / loại camera), theo trang đang xem + bộ lọc khác: slug => (tên, số). */
function ml_dem_theo_muc($tham_so)
{
    global $wpdb;
    $ids = ml_ids_ngu_canh($tham_so);
    $tax = ml_bo_loc()[$tham_so][0];
    if (!$ids || !taxonomy_exists($tax)) {
        return array();
    }
    $kq = array();
    foreach ($wpdb->get_results($wpdb->prepare("SELECT t.term_id, t.slug, t.name, COUNT(DISTINCT tr.object_id) AS so FROM {$wpdb->term_relationships} tr
        JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
        JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
        WHERE tr.object_id IN (" . implode(',', $ids) . ') GROUP BY t.term_id ORDER BY t.name', $tax)) as $r) {
        $kq[$r->slug] = array($r->name, (int) $r->so, (int) get_term_meta($r->term_id, 'thu_tu', true));
    }
    uasort($kq, function ($a, $b) {   // loại camera: theo "Thứ tự" trong admin; hãng: theo tên (thứ tự đều 0)
        return $a[2] <=> $b[2];
    });
    return $kq;
}

/** Khung bộ lọc tích chọn ở cột trái (tích nhiều mục được, kết hợp với các bộ lọc khác). */
function ml_khung_loc($tham_so)
{
    $l    = ml_bo_loc()[$tham_so];
    $chon = ml_dang_chon($tham_so);
    $dem  = ml_dem_theo_muc($tham_so);
    if (!$dem && !$chon) {
        return;
    }
    $goc = preg_replace('#/page/\d+/?#', '/', remove_query_arg(array($tham_so, 'paged', 'product-page')));
    foreach ($chon as $slug) {   // mục đang chọn nhưng 0 sản phẩm vẫn hiện để bỏ chọn được
        if (!isset($dem[$slug]) && ($t = get_term_by('slug', $slug, $l[0]))) {
            $dem[$slug] = array($t->name, 0, 0);
        }
    }
    echo '<div class="ml-side-box ml-price-filter ml-brand-filter"><h3>' . esc_html($l[1]) . '</h3><ul>';
    foreach ($dem as $slug => $d) {
        $co  = in_array($slug, $chon, true);
        $moi = $co ? array_values(array_diff($chon, array($slug))) : array_merge($chon, array($slug));
        $url = $moi ? add_query_arg($tham_so, implode(',', $moi), $goc) : $goc;
        echo '<li' . ($co ? ' class="is-active"' : '') . '><a href="' . esc_url($url) . '" rel="nofollow"' . ($co ? ' aria-current="true"' : '') . '>';
        echo '<span class="ml-check" aria-hidden="true">' . ($co ? ml_icon('check', 14) : '') . '</span>' . esc_html($d[0]) . ' <small>(' . $d[1] . ')</small></a></li>';
    }
    echo '</ul>';
    if ($chon) {
        echo '<a class="ml-filter-clear" href="' . esc_url($goc) . '">' . esc_html($l[2]) . '</a>';
    }
    echo '</div>';
}

/** Áp các bộ lọc tích chọn vào danh sách sản phẩm của trang. */
add_action('woocommerce_product_query', function ($q) {
    $tax = (array) $q->get('tax_query');
    foreach (ml_bo_loc() as $ts => $l) {
        if ($chon = ml_dang_chon($ts)) {
            $tax[] = array('taxonomy' => $l[0], 'field' => 'slug', 'terms' => $chon);
        }
    }
    $q->set('tax_query', $tax);
});

/** Trang đang lọc là bản trùng của trang danh mục → không cho Google lập chỉ mục. */
add_filter('wp_robots', function ($r) {
    if (isset($_GET['thuong-hieu']) || isset($_GET['loai']) || isset($_GET['min_price']) || isset($_GET['max_price'])) {
        $r['noindex'] = true;
    }
    return $r;
});

add_filter('loop_shop_per_page', function () {
    return 20;
});
add_filter('loop_shop_columns', function () {
    return 4;
});

// Bọc nội dung WooCommerce bằng khung của theme
remove_action('woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10);
remove_action('woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10);
remove_action('woocommerce_sidebar', 'woocommerce_get_sidebar', 10);

// Breadcrumb tiếng Việt, gọn
add_filter('woocommerce_breadcrumb_defaults', function ($d) {
    $d['delimiter']   = ' <span aria-hidden="true">/</span> ';
    $d['wrap_before'] = '<nav class="ml-breadcrumb" aria-label="Đường dẫn">';
    $d['wrap_after']  = '</nav>';
    $d['home']        = 'Trang chủ';
    return $d;
});

/** Cột trái trang danh mục: cây danh mục + thương hiệu. */
function ml_shop_sidebar()
{
    $current = is_product_category() ? get_queried_object_id() : 0;
    $cats = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0, 'orderby' => 'menu_order'));
    // Điện thoại: cột này thành ngăn trượt, mở bằng nút "Bộ lọc" (ml_nut_loc) ở đầu danh sách
    echo '<aside class="ml-shop-sidebar" id="ml-loc" aria-label="Bộ lọc sản phẩm">';
    echo '<div class="ml-loc-dau"><strong>Bộ lọc</strong><button type="button" class="ml-loc-dong" aria-label="Đóng bộ lọc">' . ml_icon('close', 22) . '</button></div>';
    if (ml_so_loc()) {
        echo '<a class="ml-loc-xoa" href="' . esc_url(ml_url_bo_loc()) . '" rel="nofollow">' . ml_icon('close', 16) . 'Xoá tất cả bộ lọc (' . ml_so_loc() . ')</a>';
    }
    echo '<div class="ml-side-box"><h3>Danh mục sản phẩm</h3><ul>';
    foreach ($cats as $cat) {
        if ($cat->slug === 'uncategorized' || $cat->slug === 'chua-phan-loai') {
            continue;
        }
        $children = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => $cat->term_id, 'orderby' => 'menu_order'));
        $active = ($current === $cat->term_id || term_is_ancestor_of($cat->term_id, $current, 'product_cat')) ? ' class="is-active"' : '';
        echo '<li' . $active . '><a href="' . esc_url(get_term_link($cat)) . '">' . esc_html($cat->name) . '</a>';
        if ($children && $active) {
            echo '<ul>';
            foreach ($children as $ch) {
                echo '<li' . ($current === $ch->term_id ? ' class="is-active"' : '') . '><a href="' . esc_url(get_term_link($ch)) . '">' . esc_html($ch->name) . '</a></li>';
            }
            echo '</ul>';
        }
        echo '</li>';
    }
    echo '</ul></div>';

    ml_khung_loc('loai');   // chỉ hiện khi trang có camera đã phân loại

    // Lọc theo giá: bấm để chọn, bấm lần nữa để bỏ (mỗi lần một khoảng)
    $dang_chon = array(isset($_GET['min_price']) ? (int) $_GET['min_price'] : -1, isset($_GET['max_price']) ? (int) $_GET['max_price'] : -1);
    $dem       = ml_dem_theo_gia();
    $goc       = remove_query_arg(array('min_price', 'max_price', 'paged', 'product-page'));
    $goc       = preg_replace('#/page/\d+/?#', '/', $goc);
    echo '<div class="ml-side-box ml-price-filter"><h3>Theo giá</h3><ul>';
    foreach (ml_khoang_gia() as $nhan => $k) {
        // "> 10 triệu" không có giá trần (max_price) trên link
        $chon = $dang_chon[0] === $k[0] && $dang_chon[1] === ($k[1] ?: -1);
        $tham = array('min_price' => $k[0]);
        if ($k[1]) {
            $tham['max_price'] = $k[1];
        }
        $url = $chon ? $goc : add_query_arg($tham, $goc);
        $tat  = !$chon && !$dem[$nhan];
        echo '<li' . ($chon ? ' class="is-active"' : '') . '>';
        echo $tat ? '<span class="is-empty">' : '<a href="' . esc_url($url) . '" rel="nofollow"' . ($chon ? ' aria-current="true"' : '') . '>';
        echo '<span class="ml-check" aria-hidden="true">' . ($chon ? ml_icon('check', 14) : '') . '</span>' . esc_html($nhan) . ' <small>(' . (int) $dem[$nhan] . ')</small>';
        echo $tat ? '</span>' : '</a>';
        echo '</li>';
    }
    echo '</ul>';
    if ($dang_chon[0] >= 0) {
        echo '<a class="ml-filter-clear" href="' . esc_url($goc) . '">Bỏ lọc giá</a>';
    }
    echo '</div>';

    if (is_tax('product_brand')) {
        // Trang riêng của một hãng: danh sách hãng là link sang trang hãng khác
        $brands = get_terms(array('taxonomy' => 'product_brand', 'hide_empty' => true));
        if ($brands && !is_wp_error($brands)) {
            echo '<div class="ml-side-box"><h3>Thương hiệu</h3><ul class="ml-brand-list">';
            foreach ($brands as $b) {
                echo '<li' . (get_queried_object_id() === $b->term_id ? ' class="is-active"' : '') . '><a href="' . esc_url(get_term_link($b)) . '">' . esc_html($b->name) . ' <span>(' . (int) $b->count . ')</span></a></li>';
            }
            echo '</ul></div>';
        }
    } else {
        ml_khung_loc('thuong-hieu');
    }

    $hotline = ml_opt('ml_hotline');
    echo '<div class="ml-side-box ml-side-cta"><p>Cần tư vấn chọn thiết bị?</p><a href="' . esc_attr(ml_tel($hotline)) . '">' . ml_icon('phone', 18) . esc_html($hotline) . '</a></div>';
    echo '</aside>';
}

/** Danh mục gốc theo thứ tự (dùng cho menu + trang chủ). */
function ml_root_product_cats()
{
    $cats = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0, 'orderby' => 'menu_order'));
    return array_values(array_filter(is_array($cats) ? $cats : array(), function ($c) {
        return !in_array($c->slug, array('uncategorized', 'chua-phan-loai'), true);
    }));
}

/**
 * Tìm kiếm luôn là tìm sản phẩm (lưới sản phẩm 4 cột, 20 sản phẩm / trang):
 * - "/?s=…" không có post_type (ô tìm cũ, link ngoài) → chuyển sang "/?s=…&post_type=product".
 * - Trang kết quả vượt quá số trang (vd. /page/9/?s=…) → về trang 1 thay vì báo 404.
 */
add_action('template_redirect', function () {
    if (is_admin() || !class_exists('WooCommerce') || !isset($_GET['s'])) {
        return;
    }
    $s = sanitize_text_field(wp_unslash($_GET['s']));
    if ((is_search() && empty($_GET['post_type'])) || (is_404() && get_query_var('paged') > 1)) {
        wp_safe_redirect(add_query_arg(array('s' => rawurlencode($s), 'post_type' => 'product'), home_url('/')), 302);
        exit;
    }
});

/* Admin: không dùng "Thẻ sản phẩm" (product_tag) → ẩn cột, menu và khung chọn thẻ cho gọn. */
add_filter('manage_edit-product_columns', function ($c) {
    unset($c['product_tag']);
    return $c;
}, 20);
add_action('admin_menu', function () {
    remove_submenu_page('edit.php?post_type=product', 'edit-tags.php?taxonomy=product_tag&amp;post_type=product');
    remove_submenu_page('edit.php?post_type=product', 'edit-tags.php?taxonomy=product_tag&post_type=product');
}, 99);
add_action('add_meta_boxes_product', function () {
    remove_meta_box('tagsdiv-product_tag', 'product', 'side');
}, 99);

/* Admin → Tất cả sản phẩm: bỏ ô lọc vô nghĩa với web trưng bày (mọi sản phẩm đều là "đơn giản", không quản lý kho);
   Việt hoá 2 chữ WooCommerce / WordPress chưa có bản dịch. */
add_filter('woocommerce_products_admin_list_table_filters', function ($f) {
    unset($f['product_type'], $f['stock_status']);
    return $f;
});
add_filter('gettext', function ($dich, $goc, $mien) {
    if ($mien === 'woocommerce' && $goc === 'Filter by visibility') {
        return 'Lọc theo hiển thị';
    }
    return $dich;
}, 10, 3);
add_filter('gettext_with_context', function ($dich, $goc, $ngu_canh, $mien) {   // nút "Filter" cạnh các ô lọc
    if ($mien === 'default' && $goc === 'Filter' && $ngu_canh === 'verb' && is_admin() && ($_GET['post_type'] ?? '') === 'product') {
        return 'Lọc';
    }
    return $dich;
}, 10, 4);

/* Admin → Tất cả sản phẩm: cột "Nhãn" (Sắp về / Ngừng kinh doanh), đặt sau cột Giá. */
add_filter('manage_edit-product_columns', function ($c) {
    $moi = array();
    foreach ($c as $k => $v) {
        $moi[$k] = $v;
        if ($k === 'price') {
            $moi['ml_nhan'] = 'Nhãn';
        }
    }
    return isset($moi['ml_nhan']) ? $moi : $c + array('ml_nhan' => 'Nhãn');
}, 30);
add_action('manage_product_posts_custom_column', function ($cot, $id) {
    if ($cot !== 'ml_nhan') {
        return;
    }
    $nhan = array('sap-ve' => array('Sắp về', '#1a6fb5'), 'ngung' => array('Ngừng kinh doanh', '#6b7785'));
    $v    = (string) get_post_meta($id, '_ml_nhan', true);
    echo isset($nhan[$v])
        ? '<span style="display:inline-block;padding:2px 8px;border-radius:3px;color:#fff;font-size:12px;background:' . $nhan[$v][1] . '">' . $nhan[$v][0] . '</span>'
        : '<span aria-hidden="true">–</span>';
}, 10, 2);

/* Danh sách sản phẩm: giãn cách hàng "Hành động hàng loạt" / các ô lọc / phân trang cho dễ nhìn. */
add_action('admin_head-edit.php', function () {
    if (($_GET['post_type'] ?? '') !== 'product') {
        return;
    }
    echo '<style>
.post-type-product .tablenav.top { height: auto; margin: 12px 0 14px; }
.post-type-product .tablenav.top .actions { padding: 0; margin-bottom: 10px; }
.post-type-product .tablenav.top .actions select,
.post-type-product .tablenav.top .actions .button { margin-bottom: 8px; }
.post-type-product .tablenav.top .tablenav-pages { margin: 2px 0 4px; }
.post-type-product .tablenav.bottom { margin-top: 12px; }
.ml-bo-loc { display: inline-block; margin: 0 0 8px 6px; line-height: 30px; }
.wp-list-table .column-ml_nhan { width: 9%; }
</style>';
});

/* Ô lọc luôn khớp bộ lọc đang áp dụng (kể cả khi bấm "Quay lại", trình duyệt hay giữ lựa chọn chưa áp dụng)
   + link "Bỏ tất cả bộ lọc". */
add_action('admin_footer-edit.php', function () {
    if (($_GET['post_type'] ?? '') !== 'product') {
        return;
    }
    $loc   = array('product_cat', 'catalog_visibility', 'product_brand', 'ml_loai', 'ml_nhan', 'ml_anh');
    $dang  = array_filter(array_intersect_key($_GET, array_flip($loc)), 'strlen');
    $bo    = admin_url('edit.php?post_type=product');
    ?>
<script>
(function () {
  function khop() {
    var p = new URLSearchParams(location.search);
    document.querySelectorAll('.tablenav.top select').forEach(function (s) {
      if (s.name === 'action') return;
      var v = p.get(s.name) || '';
      if ([].some.call(s.options, function (o) { return o.value === v; })) s.value = v;
    });
  }
  khop();
  window.addEventListener('pageshow', khop);
  <?php if ($dang) : ?>
  var nut = document.getElementById('post-query-submit');
  if (nut) nut.insertAdjacentHTML('afterend', '<a class="ml-bo-loc" href="<?php echo esc_url($bo); ?>">Bỏ tất cả bộ lọc</a>');
  <?php endif; ?>
})();
</script>
    <?php
});


/** Số bộ lọc đang chọn (loại camera, thương hiệu, khoảng giá). */
function ml_so_loc()
{
    return count(ml_dang_chon('loai')) + count(ml_dang_chon('thuong-hieu')) + (isset($_GET['min_price']) ? 1 : 0);
}

/** Link bỏ hết bộ lọc, giữ trang đang xem (danh mục / tìm kiếm) và cách sắp xếp. */
function ml_url_bo_loc()
{
    $url = remove_query_arg(array('loai', 'thuong-hieu', 'min_price', 'max_price', 'paged', 'product-page'));
    return preg_replace('#/page/\\d+/?#', '/', $url);
}

/** Nút "Bộ lọc" (chỉ hiện trên điện thoại / máy tính bảng) ở đầu danh sách + nút tròn nổi khi đã kéo qua nút này. */
function ml_nut_loc()
{
    $so    = ml_so_loc();
    $badge = $so ? '<span class="ml-nut-loc-so">' . $so . '</span>' : '';
    echo '<button type="button" class="ml-nut-loc" aria-controls="ml-loc" aria-expanded="false">' . ml_icon('filter', 18) . 'Bộ lọc' . ($so ? ' ' . $badge : '') . '</button>';
    echo '<button type="button" class="ml-nut-loc-noi" aria-controls="ml-loc" aria-label="Mở bộ lọc">' . ml_icon('filter', 22) . $badge . '</button>';
}
add_action('woocommerce_before_shop_loop', 'ml_nut_loc', 25);
add_action('woocommerce_no_products_found', 'ml_nut_loc', 5);
