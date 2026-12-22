<?php
/**
 * Hàm tiện ích dùng chung.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Giá trị mặc định cho các ô trong Tuỳ biến (Giao diện → Tuỳ biến). */
function ml_defaults()
{
    return array(
        'ml_hotline'      => '0972 375 826',
        'ml_hotline_2'    => '',
        'ml_zalo'         => '0972375826',
        'ml_email'        => 'dvkh@minhlongtek.com',
        'ml_address'      => '117/32 đường TL37, Phường An Phú Đông, Thành phố Hồ Chí Minh',
        'ml_hours'        => 'Thứ 2 – Thứ 7: 8:00 – 17:30',
        'ml_facebook'     => '',
        'ml_messenger'    => '',
        'ml_map_embed'    => '',
        'ml_company'      => "Công ty TNHH Đầu tư\nGiải pháp Công nghệ Minh Long",
        'ml_tax'          => '0315630206',
        'ml_footer_about' => 'Minh Long cung cấp dịch vụ IT Helpdesk, IT Onsite (thuê ngoài), tích hợp hệ thống, thi công hạ tầng mạng – camera cho doanh nghiệp và hộ gia đình.',
        'ml_cf7_id'       => '',
    );
}

/** Lấy cài đặt theme (có mặc định). */
function ml_opt($key)
{
    $defaults = ml_defaults();
    $default  = isset($defaults[$key]) ? $defaults[$key] : '';
    return get_theme_mod($key, $default);
}

/** "0972 375 826" -> "tel:0972375826" */
function ml_tel($phone)
{
    return 'tel:' . preg_replace('/[^0-9+]/', '', (string) $phone);
}

/** Link chat Zalo từ số điện thoại. */
function ml_zalo_link($phone = null)
{
    $phone = $phone ? $phone : ml_opt('ml_zalo');
    return 'https://zalo.me/' . preg_replace('/[^0-9]/', '', (string) $phone);
}

/** Định dạng giá kiểu Việt Nam: 15.990.000đ */
function ml_vnd($amount)
{
    return number_format((float) $amount, 0, ',', '.') . 'đ';
}

/**
 * Icon SVG nét (bộ Lucide, giấy phép ISC).
 * Dùng: echo ml_icon('phone');
 */
function ml_icon($name, $size = 20, $class = '')
{
    $paths = array(
        'phone'    => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'mail'     => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'clock'    => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'map'      => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'search'   => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'filter'   => '<path d="M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4"/>',
        'close'    => '<path d="M18 6 6 18M6 6l12 12"/>',
        'chevron'  => '<path d="m9 18 6-6-6-6"/>',
        'down'     => '<path d="m6 9 6 6 6-6"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'shield'   => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'headset'  => '<path d="M3 11h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5Zm0 0a9 9 0 1 1 18 0m0 0v5a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3Z"/><path d="M21 16v2a4 4 0 0 1-4 4h-5"/>',
        'truck'    => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
        'tag'      => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'wrench'   => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'monitor'  => '<rect width="20" height="14" x="2" y="3" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'server'   => '<rect width="20" height="8" x="2" y="2" rx="2"/><rect width="20" height="8" x="2" y="14" rx="2"/><path d="M6 6h.01M6 18h.01"/>',
        'network'  => '<rect x="16" y="16" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="9" y="2" width="6" height="6" rx="1"/><path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3M12 12V8"/>',
        'camera'   => '<path d="M16.75 12h3.632a1 1 0 0 1 .894 1.447l-2.034 4.069a1 1 0 0 1-1.708.134l-2.124-2.97"/><path d="M17.106 9.053a1 1 0 0 1 .447 1.341l-3.106 6.211a1 1 0 0 1-1.342.447L3.61 12.3a2.92 2.92 0 0 1-1.3-3.91L3.69 5.6a2.92 2.92 0 0 1 3.92-1.3z"/><path d="M2 19h3.76a2 2 0 0 0 1.8-1.1L9 15M2 21v-4M7 9h.01"/>',
        'users'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'message'  => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'bag'      => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18M16 10a4 4 0 0 1-8 0"/>',
        'arrow-up' => '<path d="m5 12 7-7 7 7M12 19V5"/>',
        'facebook' => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
    );
    $body = isset($paths[$name]) ? $paths[$name] : '';
    return sprintf(
        '<svg class="ml-icon %s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>',
        esc_attr($class),
        (int) $size,
        (int) $size,
        $body
    );
}

/**
 * Logo sàn thương mại điện tử (bộ Simple Icons, giấy phép CC0), tô màu theo chữ.
 * Dùng: echo ml_brand_icon('shopee');
 */
function ml_brand_icon($name, $size = 20)
{
    $paths = array(
        'shopee' => 'M15.9414 17.9633c.229-1.879-.981-3.077-4.1758-4.0969-1.548-.528-2.277-1.22-2.26-2.1719.065-1.056 1.048-1.825 2.352-1.85a5.2898 5.2898 0 0 1 2.8838.89c.116.072.197.06.263-.039.09-.145.315-.494.39-.62.051-.081.061-.187-.068-.281-.185-.1369-.704-.4149-.983-.5319a6.4697 6.4697 0 0 0-2.5118-.514c-1.909.008-3.4129 1.215-3.5389 2.826-.082 1.1629.494 2.1078 1.73 2.8278.262.152 1.6799.716 2.2438.892 1.774.552 2.695 1.5419 2.478 2.6969-.197 1.047-1.299 1.7239-2.818 1.7439-1.2039-.046-2.2878-.537-3.1278-1.19l-.141-.11c-.104-.08-.218-.075-.287.03-.05.077-.376.547-.458.67-.077.108-.035.168.045.234.35.293.817.613 1.134.775a6.7097 6.7097 0 0 0 2.8289.727 4.9048 4.9048 0 0 0 2.0759-.354c1.095-.465 1.8029-1.394 1.9449-2.554zM11.9986 1.4009c-2.068 0-3.7539 1.95-3.8329 4.3899h7.6657c-.08-2.44-1.765-4.3899-3.8328-4.3899zm7.8516 22.5981-.08.001-15.7843-.002c-1.074-.04-1.863-.91-1.971-1.991l-.01-.195L1.298 6.2858a.459.459 0 0 1 .45-.494h4.9748C6.8448 2.568 9.1607 0 11.9996 0c2.8388 0 5.1537 2.5689 5.2757 5.7898h4.9678a.459.459 0 0 1 .458.483l-.773 15.5883-.007.131c-.094 1.094-.979 1.9769-2.0709 2.0059z',
        'tiktok' => 'M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z',
    );
    if (!isset($paths[$name])) {
        return ml_icon('bag', $size);
    }
    return sprintf(
        '<svg class="ml-icon" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="%2$s"/></svg>',
        (int) $size,
        $paths[$name]
    );
}

/** Tiêu đề khối trang chủ + link "Xem tất cả". */
function ml_section_head($title, $link = '', $link_text = 'Xem tất cả')
{
    echo '<div class="ml-section-head"><h2 class="ml-section-title">' . esc_html($title) . '</h2>';
    if ($link) {
        echo '<a class="ml-section-more" href="' . esc_url($link) . '">' . esc_html($link_text) . ' ' . ml_icon('chevron', 16) . '</a>';
    }
    echo '</div>';
}

/** Ảnh mặc định khi bài/sản phẩm chưa có ảnh. */
function ml_placeholder_url()
{
    return ML_URI . '/assets/img/placeholder.png';
}

/** Breadcrumb đơn giản cho bài viết / trang / dịch vụ. */
function ml_breadcrumb($items)
{
    echo '<nav class="ml-breadcrumb" aria-label="Đường dẫn"><a href="' . esc_url(home_url('/')) . '">Trang chủ</a>';
    foreach ($items as $label => $url) {
        echo ' <span aria-hidden="true">/</span> ';
        if ($url) {
            echo '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        } else {
            echo '<span>' . esc_html($label) . '</span>';
        }
    }
    echo '</nav>';
}

/**
 * [ml_nut_lien_he] — nút Gọi hotline + Chat Zalo (lấy số trong Tuỳ biến), dùng trong nội dung trang.
 */
add_shortcode('ml_nut_lien_he', function () {
    $hotline = ml_opt('ml_hotline');
    return '<div class="ml-ctv-nut">'
        . '<a class="ml-btn ml-btn-red" href="' . esc_attr(ml_tel($hotline)) . '">' . ml_icon('phone', 18) . 'Gọi ' . esc_html($hotline) . '</a>'
        . '<a class="ml-btn ml-btn-zalo" href="' . esc_url(ml_zalo_link()) . '" target="_blank" rel="noopener">' . ml_icon('message', 18) . 'Chat Zalo</a>'
        . '</div>';
});
