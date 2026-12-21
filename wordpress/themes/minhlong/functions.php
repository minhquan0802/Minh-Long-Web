<?php
/**
 * Theme Minh Long — website giới thiệu & catalogue (không bán hàng online).
 * Cần PHP 8.3+ (máy và hosting AZDIGI chạy PHP 8.4). Phiên bản theme: dòng Version trong style.css.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ML_DIR', get_template_directory());
define('ML_URI', get_template_directory_uri());

require ML_DIR . '/inc/helpers.php';
require ML_DIR . '/inc/setup.php';
require ML_DIR . '/inc/media.php';
require ML_DIR . '/inc/customizer.php';
require ML_DIR . '/inc/services.php';

if (class_exists('WooCommerce')) {
    require ML_DIR . '/inc/woocommerce.php';
}
