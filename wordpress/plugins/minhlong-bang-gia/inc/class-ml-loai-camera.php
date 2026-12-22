<?php
/**
 * "Loại camera" (bán cầu, thân, PTZ…): danh sách loại quản lý trong admin (Sản phẩm → Loại camera),
 * mỗi loại có "từ khoá nhận diện" + "thứ tự". Khi nhập bảng giá, camera tự được gán loại theo tên
 * (+ quy luật mã Hikvision). Loại nhân viên gán tay thì giữ nguyên, không bị đè.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Loai_Camera
{
    const TAX      = 'loai_camera';
    const META_MAY = '_ml_loai_may';   // loại máy gán lần trước (term_id, "0" = chưa rõ) → khác hiện tại = đã sửa tay
    const DM_GOC   = 'camera-quan-sat';

    /** Loại mặc định: slug => tên, từ khoá, thứ tự hiển thị, (bản thêm vào, mặc định 1). */
    const MAU_BAN = 2;
    const MAU = array(
        'camera-ban-cau'   => array('Camera bán cầu', 'bán cầu, dome, tháp pháo, turret, ốp trần, eyeball', 1),
        'camera-than'      => array('Camera thân', 'thân, bullet, thân trụ, trụ', 2),
        'camera-ptz'       => array('Camera PTZ', 'ptz, speed dome, quay quét, xoay, pt, pan tilt', 3),
        'camera-toan-canh' => array('Camera toàn cảnh', 'toàn cảnh, fisheye, fish eye, mắt cá, 360 độ, panorama', 4),
        'camera-mini-cube' => array('Camera mini / cube', 'cube', 5, 2),
    );

    public static function init()
    {
        add_action('init', array(__CLASS__, 'dang_ky'));
        $t = self::TAX;
        add_action("{$t}_add_form_fields", array(__CLASS__, 'o_them'));
        add_action("{$t}_edit_form_fields", array(__CLASS__, 'o_sua'));
        add_action("created_{$t}", array(__CLASS__, 'luu'));
        add_action("edited_{$t}", array(__CLASS__, 'luu'));
        // Trang Sản phẩm → Loại camera: ẩn ô "Danh mục cha" + "Miêu tả" (không dùng)
        add_action('admin_head-edit-tags.php', array(__CLASS__, 'an_o_thua'));
        add_action('admin_head-term.php', array(__CLASS__, 'an_o_thua'));
        // Danh sách sản phẩm: bảng WooCommerce chia sẵn độ rộng → cột "Loại camera" bị ép còn 1 ký tự
        add_action('admin_head-edit.php', function () {
            if (($_GET['post_type'] ?? '') === 'product') {
                echo '<style>.wp-list-table .column-taxonomy-' . self::TAX . '{width:9%}</style>';
            }
        });
        add_action('restrict_manage_posts', array(__CLASS__, 'o_loc_admin'), 20);
        add_action('pre_get_posts', array(__CLASS__, 'loc_admin'));
        add_filter("manage_edit-{$t}_columns", function ($c) {
            $moi = array();
            foreach ($c as $k => $v) {
                $moi[$k] = $v;
                if ($k === 'name') {
                    $moi['tu_khoa'] = 'Từ khoá nhận diện';
                    $moi['thu_tu']  = 'Thứ tự';
                }
            }
            unset($moi['description']);
            return $moi;
        });
        add_filter("manage_{$t}_custom_column", function ($out, $cot, $id) {
            if ($cot === 'tu_khoa') {
                return esc_html(get_term_meta($id, 'tu_khoa', true));
            }
            if ($cot === 'thu_tu') {
                return (int) get_term_meta($id, 'thu_tu', true);
            }
            return $out;
        }, 10, 3);
    }

    /** Ô lọc "Loại camera" trong Sản phẩm → Tất cả sản phẩm (có mục "Chưa phân loại"). */
    public static function o_loc_admin($post_type)
    {
        if ($post_type !== 'product') {
            return;
        }
        $chon = sanitize_key($_GET['ml_loai'] ?? '');
        echo '<select name="ml_loai"><option value="">Lọc theo loại camera</option>';
        echo '<option value="chua"' . selected($chon, 'chua', false) . '>— Camera chưa phân loại —</option>';
        foreach (self::cac_loai() as $l) {
            echo '<option value="' . esc_attr($l[1]) . '"' . selected($chon, $l[1], false) . '>' . esc_html($l[2]) . '</option>';
        }
        echo '</select>';
    }

    public static function loc_admin($q)
    {
        if (!is_admin() || !$q->is_main_query() || $q->get('post_type') !== 'product' || empty($_GET['ml_loai'])) {
            return;
        }
        $chon = sanitize_key($_GET['ml_loai']);
        $tax  = (array) $q->get('tax_query');
        if ($chon === 'chua') {
            // camera (tên bắt đầu "Camera", trong danh mục Camera quan sát) chưa có loại
            $tax[] = array('taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => self::DM_GOC, 'include_children' => true);
            $tax[] = array('taxonomy' => self::TAX, 'operator' => 'NOT EXISTS');
            add_filter('posts_where', function ($w, $qq) use ($q) {
                global $wpdb;
                return $qq === $q ? $w . " AND {$wpdb->posts}.post_title LIKE 'Camera%'" : $w;
            }, 10, 2);
        } else {
            $tax[] = array('taxonomy' => self::TAX, 'field' => 'slug', 'terms' => $chon);
        }
        $q->set('tax_query', $tax);
    }

    /** Link tới danh sách camera chưa phân loại (dùng trong trang Nhập bảng giá). */
    public static function url_chua_phan_loai()
    {
        return admin_url('edit.php?post_type=product&ml_loai=chua');
    }

    public static function an_o_thua()
    {
        if (($_GET['taxonomy'] ?? '') === self::TAX) {
            echo '<style>.term-parent-wrap,.term-description-wrap{display:none}</style>';
        }
    }

    public static function dang_ky()
    {
        register_taxonomy(self::TAX, 'product', array(
            'labels' => array(
                'name' => 'Loại camera', 'singular_name' => 'Loại camera', 'menu_name' => 'Loại camera',
                'add_new_item' => 'Thêm loại camera', 'edit_item' => 'Sửa loại camera', 'search_items' => 'Tìm loại camera',
                'all_items' => 'Tất cả loại camera', 'not_found' => 'Chưa có loại nào',
            ),
            'hierarchical' => true,        // khung tích chọn trong trang sửa sản phẩm
            'public' => false, 'show_ui' => true, 'show_admin_column' => true, 'show_in_rest' => true,
            'show_in_nav_menus' => false, 'rewrite' => false, 'query_var' => false,
        ));
        // Tạo loại mặc định một lần (loại thêm ở bản sau tạo khi lên bản đó); loại khách đã xoá không tạo lại
        $da_tao = (int) get_option('ml_loai_camera_mau');
        if ($da_tao < self::MAU_BAN) {
            foreach (self::MAU as $slug => $m) {
                if (($m[3] ?? 1) > $da_tao && !term_exists($slug, self::TAX)) {
                    $t = wp_insert_term($m[0], self::TAX, array('slug' => $slug));
                    if (!is_wp_error($t)) {
                        update_term_meta($t['term_id'], 'tu_khoa', $m[1]);
                        update_term_meta($t['term_id'], 'thu_tu', $m[2]);
                    }
                }
            }
            update_option('ml_loai_camera_mau', self::MAU_BAN, false);
        }
    }

    /* ---------- Ô "Từ khoá" + "Thứ tự" trong trang Sản phẩm → Loại camera ---------- */

    public static function o_them()
    {
        ?>
        <div class="form-field"><label for="ml-tu-khoa">Từ khoá nhận diện</label>
            <input id="ml-tu-khoa" name="ml_tu_khoa" type="text" value="">
            <p>Cách nhau bằng dấu phẩy, vd. <code>4G, sim</code>. Tên camera chứa từ khoá nào thì tự gán loại này khi nhập bảng giá (từ khoá dài hơn được ưu tiên, vd. "speed dome" thắng "dome").</p></div>
        <div class="form-field"><label for="ml-thu-tu">Thứ tự</label>
            <input id="ml-thu-tu" name="ml_thu_tu" type="number" value="10" style="width:90px">
            <p>Số nhỏ đứng trước trong bộ lọc ở trang sản phẩm.</p></div>
        <?php
    }

    public static function o_sua($term)
    {
        ?>
        <tr class="form-field"><th><label for="ml-tu-khoa">Từ khoá nhận diện</label></th>
            <td><input id="ml-tu-khoa" name="ml_tu_khoa" type="text" value="<?php echo esc_attr(get_term_meta($term->term_id, 'tu_khoa', true)); ?>">
            <p class="description">Cách nhau bằng dấu phẩy. Tên camera chứa từ khoá nào thì tự gán loại này khi nhập bảng giá
            (hoặc bấm "Phân loại lại camera" trong trang Nhập bảng giá).</p></td></tr>
        <tr class="form-field"><th><label for="ml-thu-tu">Thứ tự</label></th>
            <td><input id="ml-thu-tu" name="ml_thu_tu" type="number" style="width:90px" value="<?php echo (int) get_term_meta($term->term_id, 'thu_tu', true); ?>">
            <p class="description">Số nhỏ đứng trước trong bộ lọc ở trang sản phẩm.</p></td></tr>
        <?php
    }

    public static function luu($term_id)
    {
        if (isset($_POST['ml_tu_khoa'])) {
            update_term_meta($term_id, 'tu_khoa', sanitize_text_field(wp_unslash($_POST['ml_tu_khoa'])));
        }
        if (isset($_POST['ml_thu_tu'])) {
            update_term_meta($term_id, 'thu_tu', (int) $_POST['ml_thu_tu']);
        }
    }

    /* ---------- Phân loại ---------- */

    /** Các loại, theo thứ tự: array(term_id, slug, tên, từ khoá[]). */
    public static function cac_loai()
    {
        $terms = get_terms(array('taxonomy' => self::TAX, 'hide_empty' => false));
        if (is_wp_error($terms)) {
            return array();
        }
        usort($terms, function ($a, $b) {
            return ((int) get_term_meta($a->term_id, 'thu_tu', true) <=> (int) get_term_meta($b->term_id, 'thu_tu', true)) ?: strcmp($a->name, $b->name);
        });
        $kq = array();
        foreach ($terms as $t) {
            $kw = array_filter(array_map('trim', explode(',', (string) get_term_meta($t->term_id, 'tu_khoa', true))));
            $kq[] = array($t->term_id, $t->slug, $t->name, $kw);
        }
        return $kq;
    }

    /**
     * Đoán loại từ tên (+ mã Hikvision). Trả term_id, 0 = chưa rõ.
     * Từ khoá dài hơn được xét trước ("speed dome" → PTZ, thắng "dome" → bán cầu).
     */
    public static function doan($ten, $ma)
    {
        static $loai = null, $kws = null;
        if ($loai === null) {
            $loai = self::cac_loai();
            $kws  = array();
            foreach ($loai as $l) {
                foreach ($l[3] as $kw) {
                    $kws[] = array($kw, $l[0]);
                }
            }
            usort($kws, function ($a, $b) {
                return mb_strlen($b[0]) <=> mb_strlen($a[0]);
            });
        }
        foreach ($kws as $k) {
            if (preg_match('/(?<![\p{L}\d])' . preg_quote($k[0], '/') . '(?![\p{L}\d])/iu', $ten)) {
                return $k[1];
            }
        }
        // Mã Hikvision: DS-2DE… = PTZ; DS-2CD<dòng><kiểu>…: 0/T/A = thân, 1/3/5 = bán cầu, 6 = toàn cảnh;
        // TVI DS-2CE<kiểu>…: 1 = thân, 5/7 = bán cầu
        $slug = '';
        $m = strtoupper((string) $ma);
        if (preg_match('/^DS-2(DE|DF|AE)/', $m)) {
            $slug = 'camera-ptz';
        } elseif (preg_match('/^DS-2CD\d([0-9A-Z])/', $m, $k)) {
            $slug = strpos('0TA', $k[1]) !== false ? 'camera-than' : (strpos('135', $k[1]) !== false ? 'camera-ban-cau' : ($k[1] === '6' ? 'camera-toan-canh' : ''));
        } elseif (preg_match('/^DS-2CE(\d)/', $m, $k)) {
            $slug = $k[1] === '1' ? 'camera-than' : (in_array($k[1], array('5', '7'), true) ? 'camera-ban-cau' : '');
        }
        if ($slug) {
            foreach ($loai as $l) {
                if ($l[1] === $slug) {
                    return $l[0];
                }
            }
        }
        return 0;
    }

    /** Đường dẫn danh mục ("Camera quan sát > …") hoặc sản phẩm có thuộc nhóm camera không. */
    public static function la_camera($danh_muc_hoac_id)
    {
        if (is_string($danh_muc_hoac_id)) {
            return strpos($danh_muc_hoac_id, 'Camera quan sát') === 0;
        }
        $goc = get_term_by('slug', self::DM_GOC, 'product_cat');
        if (!$goc) {
            return false;
        }
        foreach (wp_get_post_terms($danh_muc_hoac_id, 'product_cat', array('fields' => 'ids')) as $id) {
            if ((int) $id === (int) $goc->term_id || term_is_ancestor_of($goc->term_id, $id, 'product_cat')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Gán loại cho một sản phẩm. $ghi = false: chỉ tính.
     * Trả: 'gan' (đã / sẽ gán), 'chua_ro' (không đoán được), 'tay' (đã sửa tay → giữ nguyên),
     * 'khong' (không phải camera: bàn điều khiển, switch, bộ kit… → bỏ qua).
     */
    public static function ap_dung($id, $ten, $ma, $ghi = true)
    {
        if (!preg_match('/^camera\b/iu', trim($ten))) {
            return 'khong';
        }
        $hien = $id ? wp_get_object_terms($id, self::TAX, array('fields' => 'ids')) : array();
        $hien = is_wp_error($hien) ? array() : array_map('intval', $hien);
        sort($hien);
        if ($id && metadata_exists('post', $id, self::META_MAY)) {
            $may = (int) get_post_meta($id, self::META_MAY, true);
            if ($hien !== ($may ? array($may) : array())) {
                return 'tay';
            }
        } elseif ($hien) {
            return 'tay';   // có loại mà không phải máy gán → người gán
        }
        $moi = self::doan($ten, $ma);
        if ($ghi && $id) {
            wp_set_object_terms($id, $moi ? array($moi) : array(), self::TAX);
            update_post_meta($id, self::META_MAY, (string) $moi);
        }
        return $moi ? 'gan' : 'chua_ro';
    }

    /** Chạy lại cho mọi camera trên web (giữ loại đã gán tay). */
    public static function phan_loai_lai()
    {
        $kq  = array('gan' => 0, 'chua_ro' => 0, 'tay' => 0, 'khong' => 0, 'ds_chua_ro' => array());
        $ids = get_posts(array('post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
            'tax_query' => array(array('taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => self::DM_GOC, 'include_children' => true))));
        foreach ($ids as $id) {
            $ma = get_post_meta($id, '_sku', true);
            $r  = self::ap_dung($id, get_the_title($id), $ma);
            $kq[$r]++;
            if ($r === 'chua_ro') {
                $kq['ds_chua_ro'][$ma ?: '#' . $id] = get_the_title($id);
            }
        }
        return $kq;
    }
}
