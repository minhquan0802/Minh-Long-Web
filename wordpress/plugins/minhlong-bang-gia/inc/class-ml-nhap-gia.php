<?php
/**
 * Ghi danh sách sản phẩm (từ ML_Bang_Gia) vào WooCommerce.
 *
 * Quy tắc (docs/nhap-bang-gia.md):
 * - Khớp theo mã (SKU). Có rồi → cập nhật; chưa có → tạo mới. Không tạo trùng.
 * - Lần nhập sau chỉ đổi GIÁ + TÌNH TRẠNG. Tên / mô tả / ảnh chỉ đổi khi chưa ai sửa tay
 *   (so với bản máy tạo ra lần trước, lưu trong meta).
 * - Hàng của hãng có trong bảng giá mới nhưng không còn dòng nào → "Hết hàng", không xoá.
 * - Mã ngừng sản xuất → ẩn khỏi cửa hàng + hết hàng.
 * - Ảnh lấy từ Excel đánh dấu "ảnh tạm"; có ảnh thật (thư mục ảnh đặt tên theo mã) thì thay.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Nhap_Gia
{
    const META_QUAN_LY = '_ml_bang_gia';      // sản phẩm do bộ nhập quản lý: tên file nguồn
    const META_TEN     = '_ml_ten_may_tao';   // tên máy tạo lần trước (để biết có ai sửa tay không)
    const META_MO_TA   = '_ml_mo_ta_may_tao'; // md5 mô tả máy tạo lần trước
    const META_ANH_TAM = '_ml_anh_tam';       // 1 = ảnh lấy từ Excel (nhỏ), chờ ảnh thật
    const META_MO_TA_VIET = '_ml_mo_ta_viet'; // 1 = mô tả là bài viết riêng (không thay bằng danh sách thông số)

    /** Danh sách thông số (Excel) → HTML. */
    public static function html_thong_so(array $dong)
    {
        return $dong ? "<ul>\n<li>" . implode("</li>\n<li>", array_map('esc_html', $dong)) . "</li>\n</ul>" : '';
    }

    /**
     * Gắn bài mô tả viết riêng: bài viết + mục "Thông số kỹ thuật" (Excel).
     * Mô tả đã bị sửa tay trong admin (khác bản máy tạo lần trước) thì bỏ qua, trừ khi $ghi_de.
     * @return string 'ok' | 'sua-tay' | 'khong-co-sp'
     */
    public static function gan_mo_ta($ma, $bai, array $thong_so, $ghi_de = false)
    {
        $id = wc_get_product_id_by_sku($ma);
        if (!$id) {
            return 'khong-co-sp';
        }
        $p = wc_get_product($id);
        if (!$ghi_de && $p->get_meta(self::META_MO_TA) !== md5($p->get_description())) {
            return 'sua-tay';
        }
        $html = trim($bai) . ($thong_so ? "\n<h2>Thông số kỹ thuật</h2>\n" . self::html_thong_so($thong_so) : '');
        $html = wp_kses_post($html);
        $p->set_description($html);
        $p->update_meta_data(self::META_MO_TA, md5($html));
        $p->update_meta_data(self::META_MO_TA_VIET, '1');
        $p->save();
        return 'ok';
    }

    /** @var ML_Bang_Gia */
    private $bg;
    private $anh_that;   // thư mục ảnh thật (tên file = mã), có thể null
    private $log;        // hàm ghi log
    public $thong_ke = array('tao' => 0, 'cap_nhat' => 0, 'doi_gia' => 0, 'giu_ten' => 0, 'het_hang' => 0, 'an_ngung_sx' => 0, 'anh_moi' => 0, 'anh_thay' => 0);
    public $doi_gia = array();   // mã => array(cũ, mới)

    public function __construct(ML_Bang_Gia $bg, $anh_that = null, $log = null)
    {
        $this->bg       = $bg;
        $this->anh_that = $anh_that && is_dir($anh_that) ? rtrim($anh_that, '/') : null;
        $this->log      = $log ?: function ($s) {};
    }

    /**
     * Chạy nhập. $ghi = false: chỉ tính toán (xem trước những gì sẽ thay đổi), không ghi gì.
     */
    public function chay($ghi)
    {
        $hang_co_mat = array();
        foreach ($this->bg->items as $ma => $sp) {
            $hang_co_mat[$sp['hang']] = true;
            $id = wc_get_product_id_by_sku($ma);
            if ($id) {
                $this->cap_nhat(wc_get_product($id), $sp, $ghi);
            } else {
                $this->tao($sp, $ghi);
            }
        }
        $this->danh_dau_het_hang(array_keys($hang_co_mat), $ghi);
        if ($ghi) {
            $this->trang_giai_phap();
        }
        return $this;
    }

    /* ---------- Sản phẩm ---------- */

    private function tao(array $sp, $ghi)
    {
        $this->thong_ke['tao']++;
        if (!$ghi) {
            return;
        }
        $p = new WC_Product_Simple();
        $p->set_sku($sp['ma']);
        $this->dien_noi_dung($p, $sp);
        $this->dien_gia_tinh_trang($p, $sp);
        $p->set_status('publish');
        $p->update_meta_data(self::META_QUAN_LY, $sp['nguon']);
        $id = $p->save();
        $this->gan_anh($p, $sp, true);
        ($this->log)("+ {$sp['ma']}  {$sp['ten']}");
        return $id;
    }

    private function cap_nhat(WC_Product $p, array $sp, $ghi)
    {
        $this->thong_ke['cap_nhat']++;
        $gia_cu  = $p->get_regular_price() === '' ? null : (int) $p->get_regular_price();
        if ($gia_cu !== $sp['gia']) {
            $this->thong_ke['doi_gia']++;
            $this->doi_gia[$sp['ma']] = array($gia_cu, $sp['gia']);
        }
        // Tên / mô tả chỉ đổi khi vẫn là bản máy tạo (chưa ai sửa tay)
        $ten_may = $p->get_meta(self::META_TEN);
        $duoc_doi_noi_dung = $ten_may === '' || $ten_may === $p->get_name();
        if (!$duoc_doi_noi_dung) {
            $this->thong_ke['giu_ten']++;
        }
        if (!$ghi) {
            return;
        }
        if ($duoc_doi_noi_dung && $p->get_meta(self::META_MO_TA) === md5($p->get_description())) {
            $this->dien_noi_dung($p, $sp);
        } elseif ($duoc_doi_noi_dung) {
            $p->set_name($sp['ten']);
            $p->update_meta_data(self::META_TEN, $sp['ten']);
        }
        $this->dien_gia_tinh_trang($p, $sp);
        $p->update_meta_data(self::META_QUAN_LY, $sp['nguon']);
        $p->save();
        $this->gan_anh($p, $sp, false);
    }

    private function dien_noi_dung(WC_Product $p, array $sp)
    {
        $p->set_name($sp['ten']);
        $p->set_short_description($sp['dong_dau'] ? '<p>' . esc_html($sp['dong_dau']) . '</p>' : '');
        // Đã có bài mô tả viết riêng (wp ml-gia mo-ta) → giữ nguyên, không thay bằng danh sách thông số
        if (!$p->get_meta(self::META_MO_TA_VIET)) {
            $mo_ta = self::html_thong_so($sp['thong_so']);
            $p->set_description($mo_ta);
            $p->update_meta_data(self::META_MO_TA, md5($mo_ta));
        }
        $p->update_meta_data(self::META_TEN, $sp['ten']);
        $p->set_category_ids(array($this->danh_muc_id($sp['danh_muc'])));
        // Tab "Thông số kỹ thuật": thuộc tính hiển thị
        $attrs = array();
        foreach (array('Bảo hành' => $sp['bao_hanh'], 'Dòng sản phẩm' => self::dong_sach($sp['dong'])) as $ten => $gt) {
            if ($gt === '') {
                continue;
            }
            $a = new WC_Product_Attribute();
            $a->set_name($ten);
            $a->set_options(array($gt));
            $a->set_visible(true);
            $attrs[] = $a;
        }
        $p->set_attributes($attrs);
        $p->save();
        if (taxonomy_exists('product_brand')) {
            wp_set_object_terms($p->get_id(), array($this->hang_id($sp['hang'])), 'product_brand');
        }
    }

    private function dien_gia_tinh_trang(WC_Product $p, array $sp)
    {
        $p->set_regular_price($sp['gia'] === null ? '' : (string) $sp['gia']);
        $p->set_sale_price('');
        $p->update_meta_data('_ml_gia_so_luong', $sp['gia_so_luong'] === null ? '' : (string) $sp['gia_so_luong']);
        if ($sp['ngung_sx']) {
            $p->set_stock_status('outofstock');
            $p->set_catalog_visibility('hidden');
            $this->thong_ke['an_ngung_sx']++;
        } else {
            $p->set_stock_status($sp['tinh_trang']);
            if ($p->get_catalog_visibility() === 'hidden' && $p->get_meta('_ml_an_vi_ngung')) {
                $p->set_catalog_visibility('visible');
            }
        }
        $p->update_meta_data('_ml_an_vi_ngung', $sp['ngung_sx'] ? '1' : '');
    }

    /**
     * Ảnh: ảnh thật (thư mục, tên = mã) luôn được ưu tiên và thay ảnh tạm.
     * Ảnh Excel chỉ gắn khi sản phẩm chưa có ảnh nào. Ảnh do người gắn tay (không phải ảnh tạm) không đụng tới.
     */
    private function gan_anh(WC_Product $p, array $sp, $moi)
    {
        $co_anh  = (bool) $p->get_image_id();
        $anh_tam = (bool) $p->get_meta(self::META_ANH_TAM);
        $that    = $this->tim_anh_that($sp['ma']);
        if ($that && (!$co_anh || $anh_tam)) {
            $id = $this->sideload(file_get_contents($that), pathinfo($that, PATHINFO_EXTENSION), $sp, $p->get_id());
            if ($id) {
                $cu = $p->get_image_id();
                $p->set_image_id($id);
                $p->delete_meta_data(self::META_ANH_TAM);
                $p->save();
                if ($cu && $anh_tam) {
                    wp_delete_attachment($cu, true);
                }
                $this->thong_ke[$co_anh ? 'anh_thay' : 'anh_moi']++;
            }
            return;
        }
        if (!$co_anh && $sp['anh']) {
            $bytes = $sp['anh']['file']->file_bytes($sp['anh']['path']);
            $id    = $this->sideload($bytes, pathinfo($sp['anh']['path'], PATHINFO_EXTENSION), $sp, $p->get_id());
            if ($id) {
                $p->set_image_id($id);
                $p->update_meta_data(self::META_ANH_TAM, '1');
                $p->save();
                $this->thong_ke['anh_moi']++;
            }
        }
    }

    private function tim_anh_that($ma)
    {
        if (!$this->anh_that) {
            return null;
        }
        $ten = preg_replace('/[^A-Za-z0-9\-_.()]/', '_', $ma);
        foreach (array('webp', 'jpg', 'jpeg', 'png') as $ext) {
            foreach (array($ma, $ten) as $t) {
                if (is_file("{$this->anh_that}/$t.$ext")) {
                    return "{$this->anh_that}/$t.$ext";
                }
            }
        }
        return null;
    }

    /** Đưa ảnh vào Thư viện (đi qua inc/media.php của theme: thu nhỏ + WebP). */
    private function sideload($bytes, $ext, array $sp, $post_id)
    {
        if (!$bytes) {
            return 0;
        }
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $ext = strtolower($ext === 'jpeg' ? 'jpg' : $ext);
        $tmp = wp_tempnam($sp['ma']);
        file_put_contents($tmp, $bytes);
        $ten = sanitize_title($sp['hang'] . '-' . $sp['ma']) . '.' . $ext;
        $id  = media_handle_sideload(array('name' => $ten, 'tmp_name' => $tmp), $post_id, $sp['ten']);
        if (is_wp_error($id)) {
            @unlink($tmp);
            ($this->log)("  ! ảnh {$sp['ma']}: " . $id->get_error_message());
            return 0;
        }
        update_post_meta($id, '_wp_attachment_image_alt', $sp['ten']);
        return (int) $id;
    }

    /** Hàng do bộ nhập quản lý, cùng hãng, nhưng không còn trong bảng giá mới → hết hàng. */
    private function danh_dau_het_hang(array $hang, $ghi)
    {
        $ids = get_posts(array(
            'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
            'meta_query' => array(array('key' => self::META_QUAN_LY, 'compare' => 'EXISTS')),
        ));
        foreach ($ids as $id) {
            $p = wc_get_product($id);
            // Thiết bị chỉ có trong trang giải pháp (không có trong bảng giá) thì không tính là "mất khỏi bảng giá"
            if (!$p || isset($this->bg->items[$p->get_sku()]) || isset($this->ma_giai_phap()[$p->get_sku()])) {
                continue;
            }
            $hang_sp = wp_get_object_terms($id, 'product_brand', array('fields' => 'names'));
            if (!array_intersect((array) $hang_sp, $hang) || $p->get_stock_status() === 'outofstock') {
                continue;
            }
            $this->thong_ke['het_hang']++;
            if ($ghi) {
                $p->set_stock_status('outofstock');
                $p->save();
                ($this->log)("- {$p->get_sku()} không còn trong bảng giá → hết hàng");
            }
        }
    }

    /** Mã của các thiết bị trong trang giải pháp. */
    private function ma_giai_phap()
    {
        static $ma = null;
        if ($ma === null) {
            $ma = array();
            foreach ($this->bg->giai_phap as $ds) {
                foreach ($ds as $tb) {
                    $ma[$tb['ma']] = true;
                }
            }
        }
        return $ma;
    }

    /* ---------- Dọn hàng mẫu (demo) ---------- */

    /**
     * Xoá sản phẩm KHÔNG do bộ nhập quản lý (hàng demo) + ảnh riêng của chúng,
     * rồi xoá danh mục / thương hiệu không còn sản phẩm nào. Trả về số lượng để báo.
     */
    public static function don_hang_mau($ghi, $log = null)
    {
        $log = $log ?: function ($s) {};
        $ids = get_posts(array(
            'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids',
            'meta_query' => array(array('key' => self::META_QUAN_LY, 'compare' => 'NOT EXISTS')),
        ));
        $kq = array('san_pham' => count($ids), 'anh' => 0, 'danh_muc' => 0, 'hang' => 0);
        if (!$ghi) {
            return $kq;
        }
        foreach ($ids as $id) {
            $p = wc_get_product($id);
            $anh = array_filter(array_merge(array($p->get_image_id()), $p->get_gallery_image_ids()));
            $p->delete(true);
            foreach ($anh as $a) {
                if (!self::anh_con_dung($a)) {
                    wp_delete_attachment($a, true);
                    $kq['anh']++;
                }
            }
        }
        // Danh mục / thương hiệu rỗng (đếm lại sau khi xoá)
        foreach (array('product_cat' => 'danh_muc', 'product_brand' => 'hang') as $tax => $k) {
            if (!taxonomy_exists($tax)) {
                continue;
            }
            wp_update_term_count_now(get_terms(array('taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'ids')), $tax);
            $con_lai = 1;
            while ($con_lai) {   // xoá từ lá lên gốc
                $con_lai = 0;
                foreach (get_terms(array('taxonomy' => $tax, 'hide_empty' => false)) as $t) {
                    if ((int) $t->count === 0 && !get_terms(array('taxonomy' => $tax, 'parent' => $t->term_id, 'hide_empty' => false, 'fields' => 'ids'))
                        && (int) $t->term_id !== (int) get_option('default_product_cat')) {
                        wp_delete_term($t->term_id, $tax);
                        $kq[$k]++;
                        $con_lai++;
                    }
                }
            }
        }
        $log("Đã xoá {$kq['san_pham']} sản phẩm mẫu, {$kq['anh']} ảnh, {$kq['danh_muc']} danh mục rỗng, {$kq['hang']} thương hiệu rỗng");
        return $kq;
    }

    /** Ảnh còn được dùng ở chỗ khác (ảnh đại diện bài / trang, thư viện ảnh SP, logo thương hiệu, Tuỳ biến)? */
    private static function anh_con_dung($id)
    {
        global $wpdb;
        $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE (meta_key = '_thumbnail_id' AND meta_value = %d) OR (meta_key = '_product_image_gallery' AND FIND_IN_SET(%d, meta_value))", $id, $id));
        $n += (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value = %d", $id));
        foreach (get_theme_mods() as $v) {
            $n += ((string) $v === (string) $id) ? 1 : 0;
        }
        return $n > 0;
    }

    /* ---------- Danh mục, hãng ---------- */

    /** "Camera quan sát > Camera IP" → id danh mục con (tạo nếu chưa có). */
    private function danh_muc_id($duong_dan)
    {
        static $cache = array();
        if (isset($cache[$duong_dan])) {
            return $cache[$duong_dan];
        }
        $cha = 0;
        foreach (array_map('trim', explode('>', $duong_dan)) as $i => $ten) {
            $slug = sanitize_title($ten);
            $t    = get_term_by('slug', $slug, 'product_cat');
            if (!$t) {
                $r = wp_insert_term($ten, 'product_cat', array('slug' => $slug, 'parent' => $cha));
                $id = is_wp_error($r) ? (int) $r->get_error_data('term_exists') : (int) $r['term_id'];
            } else {
                $id = (int) $t->term_id;
                if ((int) $t->parent !== $cha) {
                    wp_update_term($id, 'product_cat', array('parent' => $cha));
                }
            }
            $cha = $id;
        }
        return $cache[$duong_dan] = $cha;
    }

    private function hang_id($ten)
    {
        $t = get_term_by('name', $ten, 'product_brand') ?: get_term_by('slug', sanitize_title($ten), 'product_brand');
        if ($t) {
            return (int) $t->term_id;
        }
        $r = wp_insert_term($ten, 'product_brand');
        return is_wp_error($r) ? (int) $r->get_error_data('term_exists') : (int) $r['term_id'];
    }

    /** "RANGER SERIES" → "Ranger series"; dòng là tên sheet / quá dài thì bỏ. */
    private static function dong_sach($dong)
    {
        $dong = trim((string) $dong);
        if ($dong === '' || mb_strlen($dong) > 50) {
            return '';
        }
        return ML_Bang_Gia::bo_viet_hoa($dong);
    }

    /* ---------- Trang giải pháp ---------- */

    const TRANG_GIAI_PHAP = array(
        'Giải pháp Văn phòng' => array('giai-phap-camera-van-phong', 'Giải pháp camera & an ninh cho văn phòng'),
        'Giải pháp Nhà máy'   => array('giai-phap-camera-nha-may', 'Giải pháp camera & an ninh cho nhà máy'),
    );

    /** Tạo / cập nhật trang giải pháp; trang đã bị sửa tay thì giữ nguyên. Mã chưa có → sản phẩm "Liên hệ". */
    private function trang_giai_phap()
    {
        foreach ($this->bg->giai_phap as $sheet => $ds) {
            if (!isset(self::TRANG_GIAI_PHAP[$sheet])) {
                continue;
            }
            list($slug, $tieu_de) = self::TRANG_GIAI_PHAP[$sheet];
            $html = '<p>Danh sách thiết bị Minh Long đề xuất cho hệ thống camera và an ninh ' . esc_html(mb_strtolower(str_replace('Giải pháp ', '', $sheet))) . '. Liên hệ để được khảo sát và báo giá trọn gói.</p>' . "\n";
            $nhom = '';
            foreach ($ds as $tb) {
                $id = wc_get_product_id_by_sku($tb['ma']);
                if (!$id) {
                    $id = $this->tao(array(
                        'ma' => $tb['ma'], 'hang' => $tb['hang'], 'ten' => ML_Bang_Gia::dat_ten($tb['he_thong'], $tb['hang'], $tb['ma'], 'Thiết bị'),
                        'dong_dau' => '', 'thong_so' => ML_Bang_Gia::tach_dong($tb['tinh_nang']), 'anh' => null, 'ngung_sx' => false,
                        'gia' => null, 'gia_so_luong' => null, 'tinh_trang' => 'instock', 'bao_hanh' => '', 'dong' => '',
                        'nguon' => $sheet, 'danh_muc' => self::danh_muc_giai_phap($tb['he_thong']),
                    ), true);
                } elseif (!isset($this->bg->items[$tb['ma']])) {
                    // Đã tạo từ lần trước: vẫn bán ("Liên hệ") + nhận ảnh chính hãng nếu đã tải
                    $p = wc_get_product($id);
                    if ($p->get_stock_status() !== 'instock') {
                        $p->set_stock_status('instock');
                        $p->save();
                    }
                    $this->gan_anh($p, array('ma' => $tb['ma'], 'hang' => $tb['hang'], 'ten' => $p->get_name(), 'anh' => null), false);
                }
                if ($tb['he_thong'] !== $nhom) {
                    $nhom  = $tb['he_thong'];
                    $html .= ($html && strpos($html, '<h2>') !== false ? "</ul>\n" : '') . '<h2>' . esc_html($nhom) . "</h2>\n<ul>\n";
                }
                $p     = wc_get_product($id);
                $dong1 = ML_Bang_Gia::tach_dong($tb['tinh_nang'])[0] ?? '';
                $html .= '<li><a href="' . esc_url(wp_make_link_relative(get_permalink($id))) . '">' . esc_html($p ? $p->get_name() : $tb['ma']) . '</a>' . ($dong1 ? ' — ' . esc_html($dong1) : '') . "</li>\n";
            }
            $html .= "</ul>\n";
            $trang = get_page_by_path($slug);
            if ($trang && get_post_meta($trang->ID, self::META_MO_TA, true) !== md5($trang->post_content)) {
                ($this->log)("= Trang $slug đã được sửa tay → giữ nguyên");
                continue;
            }
            $id = wp_insert_post(array('ID' => $trang ? $trang->ID : 0, 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $tieu_de, 'post_content' => $html));
            update_post_meta($id, self::META_MO_TA, md5(get_post_field('post_content', $id)));
            ($this->log)("# Trang giải pháp: /$slug/");
        }
    }

    private static function danh_muc_giai_phap($he_thong)
    {
        $t = mb_strtolower($he_thong);
        if (strpos($t, 'camera') === 0) {
            return 'Camera quan sát > Camera IP';
        }
        if (strpos($t, 'đầu ghi') === 0) {
            return 'Đầu ghi hình > Đầu ghi NVR';
        }
        if (strpos($t, 'bộ chia mạng') === 0 || strpos($t, 'switch') !== false) {
            return 'Thiết bị mạng > Switch';
        }
        if (strpos($t, 'phần mềm') === 0) {
            return 'Phần mềm';
        }
        return 'Thiết bị an ninh > Kiểm soát ra vào';
    }
}
