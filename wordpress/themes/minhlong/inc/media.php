<?php
/**
 * Ảnh tải lên: gọn để đỡ tốn dung lượng host.
 * - Ảnh gốc thu về cạnh dài tối đa ML_IMAGE_MAX px và đổi sang WebP (nếu máy chủ hỗ trợ),
 *   ghi đè luôn file gốc, không giữ bản to như mặc định WordPress.
 * - Chỉ tạo 5 cỡ theme thật sự dùng; các cỡ còn lại hiển thị bằng ảnh gốc + srcset.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ML_IMAGE_MAX', 1920);   // đủ cho banner màn hình rộng
define('ML_IMAGE_QUALITY', 82);

/** Có đổi sang WebP được không (máy chủ không hỗ trợ thì giữ định dạng cũ). */
function ml_can_webp()
{
    static $ok = null;
    if ($ok === null) {
        $ok = wp_image_editor_supports(array('mime_type' => 'image/webp'));
    }
    return $ok;
}

/** Thu nhỏ + đổi WebP ngay khi file vừa tải lên (cả upload trong admin lẫn nhập bằng lệnh). */
add_filter('wp_handle_upload', function ($upload) {
    if (!empty($upload['error']) || !in_array($upload['type'], array('image/jpeg', 'image/png', 'image/webp'), true)) {
        return $upload;
    }
    $file = $upload['file'];
    // PNG dạng bảng màu (palette, hay gặp ở ảnh dán trong Excel): GD không xuất WebP được → đổi sang ảnh màu đầy đủ trước
    if ($upload['type'] === 'image/png' && function_exists('imagecreatefrompng')) {
        $im = @imagecreatefrompng($file);
        if ($im && !imageistruecolor($im)) {
            imagepalettetotruecolor($im);
            imagealphablending($im, false);
            imagesavealpha($im, true);
            imagepng($im, $file);
        }
    }
    $editor = wp_get_image_editor($file);
    if (is_wp_error($editor)) {
        return $upload;
    }
    // Ảnh chụp điện thoại hay bị xoay qua EXIF: xoay thẳng trước khi lưu (EXIF mất sau khi lưu lại)
    if (method_exists($editor, 'maybe_exif_rotate')) {
        $editor->maybe_exif_rotate();
    }
    $size     = $editor->get_size();
    $too_big  = max($size['width'], $size['height']) > ML_IMAGE_MAX;
    $to_webp  = $upload['type'] !== 'image/webp' && ml_can_webp();
    if (!$too_big && !$to_webp) {
        return $upload;
    }
    if ($too_big) {
        $editor->resize(ML_IMAGE_MAX, ML_IMAGE_MAX, false);
    }
    $editor->set_quality(ML_IMAGE_QUALITY);

    $mime = $to_webp ? 'image/webp' : $upload['type'];
    $dest = $to_webp ? pathinfo($file, PATHINFO_FILENAME) . '.webp' : basename($file);
    // Chỉ đổi tên khi thật sự đã có file .webp trùng (wp_unique_filename coi cả file .jpg gốc là trùng → thêm "-1" thừa)
    if ($to_webp && file_exists(dirname($file) . '/' . $dest)) {
        $dest = wp_unique_filename(dirname($file), $dest);
    }
    $saved = $editor->save(dirname($file) . '/' . $dest, $mime);
    if (is_wp_error($saved)) {
        return $upload;
    }
    if ($saved['path'] !== $file) {
        wp_delete_file($file);
    }
    $upload['file'] = $saved['path'];
    $upload['url']  = trailingslashit(dirname($upload['url'])) . basename($saved['path']);
    $upload['type'] = $saved['mime-type'];
    return $upload;
});

// Đã tự thu nhỏ ở trên → tắt bản "-scaled" của WordPress (vốn giữ lại cả ảnh gốc to)
add_filter('big_image_size_threshold', '__return_false');

// Các cỡ con cũng lưu WebP, cùng chất lượng
add_filter('image_editor_output_format', function ($formats) {
    if (ml_can_webp()) {
        $formats['image/jpeg'] = 'image/webp';
        $formats['image/png']  = 'image/webp';
    }
    return $formats;
});
add_filter('wp_editor_set_quality', function () {
    return ML_IMAGE_QUALITY;
});

/**
 * Chỉ tạo các cỡ đang dùng:
 *   thumbnail 150 (admin + ảnh nhỏ dưới ảnh sản phẩm), medium 300 (logo thương hiệu, admin),
 *   ml-card 480×320 (thẻ dịch vụ / bài viết), woocommerce_thumbnail 500 (thẻ sản phẩm),
 *   woocommerce_single 800 (ảnh chính trang sản phẩm).
 * Banner, ảnh bìa bài viết dùng ảnh gốc (đã ≤ 1920px) kèm srcset.
 */
add_filter('intermediate_image_sizes_advanced', function ($sizes) {
    foreach (array('medium_large', 'large', '1536x1536', '2048x2048', 'ml-hero', 'woocommerce_gallery_thumbnail') as $name) {
        unset($sizes[$name]);
    }
    return $sizes;
});
add_filter('woocommerce_gallery_thumbnail_size', function () {
    return 'thumbnail';
});

/**
 * Ảnh nhỏ (vd. ảnh lấy từ bảng giá Excel, cạnh dài < 400px): hiện tối đa gấp đôi cỡ thật.
 * Đúng cỡ thật thì nét nhưng quá bé; phóng hết khung thì mờ. CSS vẫn giới hạn không vượt khung.
 */
add_filter('wp_get_attachment_image_attributes', function ($attr, $attachment) {
    $meta = wp_get_attachment_metadata($attachment->ID);
    if (empty($meta['width']) || empty($meta['height']) || max($meta['width'], $meta['height']) >= 400) {
        return $attr;
    }
    $attr['style'] = trim(($attr['style'] ?? '') . ' width:' . (2 * (int) $meta['width']) . 'px;');
    return $attr;
}, 10, 2);
