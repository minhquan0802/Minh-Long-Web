<?php
/**
 * Plugin Name: Minh Long – Nhập bảng giá
 * Description: Nhập bảng giá nhà cung cấp (Excel Hikvision, IMOU…) thành sản phẩm WooCommerce: đọc, xem trước, rồi mới ghi.
 * Version: 0.2.0
 * Requires at least: 7.2
 * Requires PHP: 8.3
 * Author: Minh Long
 * Text Domain: minhlong-bang-gia
 *
 * Kế hoạch & quy tắc: docs/nhap-bang-gia.md
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ML_BG_DIR', __DIR__);

require ML_BG_DIR . '/inc/class-ml-xlsx.php';
require ML_BG_DIR . '/inc/class-ml-bang-gia.php';
require ML_BG_DIR . '/inc/class-ml-nhap-gia.php';
require ML_BG_DIR . '/inc/class-ml-anh-hikvision.php';
require ML_BG_DIR . '/inc/class-ml-nguon-mo-ta.php';
require ML_BG_DIR . '/inc/class-ml-anh-imou.php';
require ML_BG_DIR . '/inc/class-ml-loai-camera.php';
ML_Loai_Camera::init();

if (is_admin()) {
    require ML_BG_DIR . '/inc/class-ml-admin.php';
    ML_Bang_Gia_Admin::init();
}

if (defined('WP_CLI') && WP_CLI) {
    require ML_BG_DIR . '/inc/class-ml-cli.php';
    WP_CLI::add_command('ml-gia', 'ML_Bang_Gia_CLI');
}

/** Hãng mặc định đoán từ tên file (bảng giá nhà phân phối thường ghi tên hãng ở đầu tên file). */
function ml_bg_hang_tu_ten_file($file)
{
    $ten = mb_strtoupper(basename($file));
    foreach (array('HIKVISION' => 'Hikvision', 'IMOU' => 'IMOU', 'DAHUA' => 'Dahua', 'EZVIZ' => 'Ezviz', 'KBVISION' => 'KBVision') as $k => $hang) {
        if (strpos($ten, $k) !== false) {
            return $hang;
        }
    }
    return '';
}

/** Nguồn ghi kèm sản phẩm, vd. "HIKVISION -T12-2026- LÊ HOÀNG VIỆT NAM". */
function ml_bg_nguon_tu_ten_file($file)
{
    return trim(preg_replace('/\.xlsx$/i', '', basename($file)));
}

/** Thư mục ảnh chính hãng + bản lưu tạm sitemap: uploads/ml-bang-gia/anh-that (chặn truy cập từ ngoài). */
function ml_bg_thu_muc_anh()
{
    $goc = wp_upload_dir()['basedir'] . '/ml-bang-gia';
    if (!is_dir("$goc/anh-that")) {
        wp_mkdir_p("$goc/anh-that");
    }
    if (!is_file("$goc/.htaccess")) {
        file_put_contents("$goc/.htaccess", "Require all denied\nDeny from all\n");
        file_put_contents("$goc/index.php", "<?php // Silence is golden.\n");
    }
    return "$goc/anh-that";
}
