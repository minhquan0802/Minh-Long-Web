<?php
/**
 * Ghi danh sách sản phẩm (từ ML_Bang_Gia) vào WooCommerce.
 *
 * Quy tắc (docs/nhap-bang-gia.md):
 * - Khớp theo mã (SKU). Có rồi → cập nhật; chưa có → tạo mới. Không tạo trùng.
 * - Lần nhập sau chỉ đổi GIÁ + TÌNH TRẠNG. Tên / mô tả / ảnh chỉ đổi khi chưa ai sửa tay
 *   (so với bản máy tạo ra lần trước, lưu trong meta).
 * - Sản phẩm không có trong bảng giá mới: để nguyên, không đụng tới.
 * - Mã ngừng sản xuất → ẩn khỏi web. (Web chỉ trưng bày giá: không có "hết hàng".)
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
    public $thong_ke = array('tao' => 0, 'cap_nhat' => 0, 'doi_gia' => 0, 'giu_ten' => 0, 'an_ngung_sx' => 0, 'anh_moi' => 0, 'anh_thay' => 0, 'chua_ro_loai' => 0);
    public $ds_chua_ro_loai = array();
    public $ds_giu_ten = array();        // tên đã sửa tay (giữ nguyên): mã => tên trên web   // camera không đoán được loại: mã => tên
    public $doi_gia = array();   // mã => array(cũ, mới)
    public $ds_tao = array();    // mã => array(tên, giá, danh mục) — để xem trước
    /** Dữ liệu để hoàn tác lần nhập: sản phẩm tạo mới + giá / tình trạng cũ của sản phẩm bị cập nhật. */
    public $hoan_tac = array('tao' => array(), 'cu' => array());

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
        $this->xu_ly(array_keys($this->bg->items), $ghi);
        $this->hoan_tat($ghi);
        return $this;
    }

    /** Nhập một phần danh sách (theo mã) — trang admin chạy từng lô để không quá giới hạn thời gian của host. */
    public function xu_ly(array $cac_ma, $ghi)
    {
        foreach ($cac_ma as $ma) {
            $sp = $this->bg->items[$ma];
            $id = wc_get_product_id_by_sku($ma);
            if ($id) {
                $this->cap_nhat(wc_get_product($id), $sp, $ghi);
            } else {
                $this->tao($sp, $ghi);
            }
        }
        return $this;
    }

    /** Bước cuối: trang giải pháp. (Sản phẩm không có trong bảng giá mới thì để nguyên.) */
    public function hoan_tat($ghi)
    {
        if ($ghi) {
            $this->trang_giai_phap();
        } else {
            // Xem trước: thiết bị chỉ có trong trang giải pháp, chưa có trên web → cũng sẽ được tạo
            $da_xet = array();
            foreach ($this->bg->giai_phap as $sheet => $ds) {
                foreach ($ds as $tb) {
                    $ma = $tb['ma'];
                    if (isset($this->bg->items[$ma]) || isset($da_xet[$ma]) || wc_get_product_id_by_sku($ma)) {
                        continue;
                    }
                    $da_xet[$ma] = true;
                    $this->thong_ke['tao']++;
                    $this->ds_tao[$ma] = array(ML_Bang_Gia::dat_ten($tb['he_thong'], $tb['hang'], $ma, 'Thiết bị'), null, self::danh_muc_giai_phap($tb['he_thong']) . " (thiết bị trong trang $sheet)");
                }
            }
        }
        return $this;
    }

    /**
     * Gắn link trang sản phẩm chính hãng (meta _ml_link_hang, theme hiện "Xem thông tin chính hãng…").
     * Hikvision theo mã (sitemap hikvision.com), IMOU theo dòng sản phẩm ("Tên gọi" → imou.com/vn).
     * Chỉ đọc sitemap (lưu tạm 7 ngày), không tải từng trang. Không tìm thấy thì giữ link cũ (nếu có).
     * @return int số sản phẩm có link
     */
    public function gan_lien_ket(array $cac_ma)
    {
        $thu_muc = $this->anh_that ?: ml_bg_thu_muc_anh();
        $hik  = new ML_Anh_Hikvision($thu_muc);
        $imou = new ML_Anh_Imou($thu_muc);
        $da_doc_hik = false;
        $co = 0;
        foreach ($cac_ma as $ma) {
            $sp = $this->bg->items[$ma] ?? null;
            $id = $sp ? wc_get_product_id_by_sku($ma) : 0;
            if (!$id) {
                continue;
            }
            $url = null;
            if ($sp['hang'] === 'Hikvision') {
                if (!$da_doc_hik) {
                    $hik->doc_sitemap();
                    $da_doc_hik = true;
                }
                $url = $hik->tim_trang($ma);
            } elseif ($sp['hang'] === 'IMOU') {
                $url = $imou->tim_trang($sp['ten_goi'] ?? '', $sp['ten']);
            }
            if ($url) {
                update_post_meta($id, '_ml_link_hang', esc_url_raw($url));
                $co++;
            }
        }
        return $co;
    }

    /** Chỉ gắn ảnh thật (thư mục ảnh) cho một mã — dùng sau khi tải ảnh chính hãng, không đụng giá / nội dung. */
    public function gan_anh_that($ma)
    {
        $id = wc_get_product_id_by_sku($ma);
        if (!$id || !isset($this->bg->items[$ma])) {
            return false;
        }
        $sp = $this->bg->items[$ma];
        $sp['anh'] = null;   // không dùng lại ảnh Excel ở bước này
        $truoc = $this->thong_ke['anh_moi'] + $this->thong_ke['anh_thay'];
        $this->gan_anh(wc_get_product($id), $sp, false);
        return $this->thong_ke['anh_moi'] + $this->thong_ke['anh_thay'] > $truoc;
    }

    /** Mã cần ảnh thật: sản phẩm chưa có ảnh hoặc đang dùng ảnh tạm từ Excel. */
    public static function can_anh_that($ma)
    {
        $id = wc_get_product_id_by_sku($ma);
        if (!$id) {
            return false;
        }
        return !get_post_thumbnail_id($id) || get_post_meta($id, self::META_ANH_TAM, true);
    }

    /** Giá / tình trạng hiện tại của sản phẩm (để hoàn tác). */
    private static function anh_chup(WC_Product $p)
    {
        return array('gia' => $p->get_regular_price(), 'gia_km' => $p->get_sale_price(), 'kho' => $p->get_stock_status(), 'hien' => $p->get_catalog_visibility(), 'nhan' => (string) $p->get_meta('_ml_nhan'),
            'loai' => wp_get_object_terms($p->get_id(), ML_Loai_Camera::TAX, array('fields' => 'ids')), 'loai_may' => get_post_meta($p->get_id(), ML_Loai_Camera::META_MAY, true));
    }

    /**
     * Hoàn tác một lần nhập: trả giá / tình trạng cũ, chuyển sản phẩm tạo mới vào thùng rác.
     * (Tên, mô tả, ảnh đã đổi thì giữ nguyên.)
     */
    public static function hoan_tac(array $du_lieu)
    {
        $kq = array('tra_gia' => 0, 'xoa' => 0);
        foreach ($du_lieu['cu'] as $id => $c) {
            $p = wc_get_product($id);
            if (!$p) {
                continue;
            }
            $p->set_regular_price($c['gia']);
            $p->set_sale_price($c['gia_km']);
            $p->set_stock_status($c['kho']);
            $p->set_catalog_visibility($c['hien']);
            if (isset($c['nhan'])) {
                $p->update_meta_data('_ml_nhan', $c['nhan']);
            }
            $p->save();
            if (isset($c['loai']) && is_array($c['loai'])) {
                wp_set_object_terms($id, array_map('intval', $c['loai']), ML_Loai_Camera::TAX);
                $c['loai_may'] === '' ? delete_post_meta($id, ML_Loai_Camera::META_MAY) : update_post_meta($id, ML_Loai_Camera::META_MAY, $c['loai_may']);
            }
            $kq['tra_gia']++;
        }
        foreach ($du_lieu['tao'] as $id) {
            if (get_post($id)) {
                wp_trash_post($id);
                $kq['xoa']++;
            }
        }
        return $kq;
    }

    /* ---------- Sản phẩm ---------- */

    private function tao(array $sp, $ghi)
    {
        $this->thong_ke['tao']++;
        $this->ds_tao[$sp['ma']] = array($sp['ten'], $sp['gia'], $sp['danh_muc']);
        if (!$ghi) {
            $this->gan_loai(0, $sp, false);
            return;
        }
        $p = new WC_Product_Simple();
        $p->set_sku($sp['ma']);
        $this->dien_noi_dung($p, $sp);
        $this->dien_gia_tinh_trang($p, $sp);
        $p->set_status('publish');
        $p->update_meta_data(self::META_QUAN_LY, $sp['nguon']);
        $id = $p->save();
        $this->hoan_tac['tao'][] = $id;
        $this->gan_loai($id, $sp, true);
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
            $this->ds_giu_ten[$sp['ma']] = $p->get_name();
        }
        if (!$ghi) {
            $this->gan_loai($p->get_id(), $sp, false, $p->get_name());
            return;
        }
        $this->hoan_tac['cu'][$p->get_id()] = self::anh_chup($p);
        if ($duoc_doi_noi_dung && $p->get_meta(self::META_MO_TA) === md5($p->get_description())) {
            $this->dien_noi_dung($p, $sp);
        } elseif ($duoc_doi_noi_dung) {
            $p->set_name($sp['ten']);
            $p->update_meta_data(self::META_TEN, $sp['ten']);
        }
        $this->dien_gia_tinh_trang($p, $sp);
        $p->update_meta_data(self::META_QUAN_LY, $sp['nguon']);
        $p->save();
        $this->gan_loai($p->get_id(), $sp, true, $p->get_name());
        $this->gan_anh($p, $sp, false);
    }

    /** Camera: tự gán "Loại camera" theo tên / mã (giữ loại đã gán tay). */
    private function gan_loai($id, array $sp, $ghi, $ten = null)
    {
        if (!ML_Loai_Camera::la_camera($sp['danh_muc'])) {
            return;
        }
        if (ML_Loai_Camera::ap_dung($id, $ten ?? $sp['ten'], $sp['ma'], $ghi) === 'chua_ro') {
            $this->thong_ke['chua_ro_loai']++;
            $this->ds_chua_ro_loai[$sp['ma']] = $ten ?? $sp['ten'];
        }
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
        // Web chỉ trưng bày giá: không có "hết hàng". Không bán nữa = ẩn khỏi web.
        $p->set_stock_status('instock');
        if ($sp['ngung_sx']) {
            $p->set_catalog_visibility('hidden');
            $this->thong_ke['an_ngung_sx']++;
        } elseif ($p->get_catalog_visibility() === 'hidden' && $p->get_meta('_ml_an_vi_ngung')) {
            $p->set_catalog_visibility('visible');   // hết nằm trong danh sách ngừng SX → hiện lại
        }
        $p->update_meta_data('_ml_an_vi_ngung', $sp['ngung_sx'] ? '1' : '');
        // Nhãn theo cột tình trạng: "ngung" = Ngừng kinh doanh, "sap-ve" = Sắp về (theme hiện nhãn)
        $p->update_meta_data('_ml_nhan', $sp['nhan'] ?? '');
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
                    // Đã tạo từ lần trước: nhận ảnh chính hãng nếu đã tải
                    $p = wc_get_product($id);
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
