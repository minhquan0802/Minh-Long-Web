<?php
/**
 * Trang "Sản phẩm → Nhập bảng giá" trong wp-admin: nhân viên tự nhập bảng giá nhà cung cấp, không cần lệnh.
 *
 * 1. Tải file Excel lên → web đọc và XEM TRƯỚC thay đổi (chưa ghi gì).
 * 2. Bấm "Xác nhận nhập" → trình duyệt gọi web xử lý TỪNG LÔ (để không quá giới hạn thời gian của host),
 *    có thanh tiến độ; đóng trang giữa chừng thì mở lại bấm "Tiếp tục".
 * 3. (Tuỳ chọn) tải ảnh chính hãng Hikvision cho sản phẩm còn ảnh tạm.
 * 4. Lịch sử các lần nhập + nút "Hoàn tác" cho lần gần nhất (trả giá / tình trạng cũ, bỏ sản phẩm mới tạo).
 *
 * File tải lên lưu trong uploads/ml-bang-gia/<lần nhập>/ (chặn truy cập từ ngoài bằng .htaccess).
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Bang_Gia_Admin
{
    const TRANG    = 'ml-nhap-bang-gia';
    const QUYEN    = 'manage_woocommerce';
    const LICH_SU  = 'ml_bg_lich_su';     // option: danh sách id các lần nhập (mới nhất trước)
    const LO_SP    = 20;                  // số sản phẩm mỗi lô
    const LO_ANH   = 6;                   // số ảnh Hikvision mỗi lô (~2 giây / ảnh)
    const GIU_LAI  = 15;                  // giữ lịch sử bao nhiêu lần nhập

    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_ml_bg_tai_len', array(__CLASS__, 'tai_len'));
        add_action('admin_post_ml_bg_huy', array(__CLASS__, 'huy'));
        add_action('admin_post_ml_bg_hoan_tac', array(__CLASS__, 'xu_ly_hoan_tac'));
        add_action('admin_post_ml_bg_tai_csv', array(__CLASS__, 'tai_csv'));
        add_action('admin_post_ml_bg_phan_loai', array(__CLASS__, 'phan_loai'));
        // Sản phẩm → Tất cả sản phẩm: lọc theo nhãn "Sắp về" / "Ngừng kinh doanh" (từ cột tình trạng của bảng giá)
        add_action('restrict_manage_posts', function ($pt) {
            if ($pt !== 'product') {
                return;
            }
            $chon = sanitize_key($_GET['ml_nhan'] ?? '');
            echo '<select name="ml_nhan"><option value="">Lọc theo nhãn</option>';
            foreach (array('sap-ve' => 'Sắp về', 'ngung' => 'Ngừng kinh doanh') as $k => $v) {
                echo '<option value="' . $k . '"' . selected($chon, $k, false) . '>' . $v . '</option>';
            }
            echo '</select>';
        }, 21);
        // Lọc theo ảnh: chưa có ảnh / ảnh tạm lấy từ Excel (chờ thay ảnh chính hãng)
        add_action('restrict_manage_posts', function ($pt) {
            if ($pt !== 'product') {
                return;
            }
            $chon = sanitize_key($_GET['ml_anh'] ?? '');
            echo '<select name="ml_anh"><option value="">Lọc theo ảnh</option>';
            foreach (array('khong' => 'Chưa có ảnh', 'tam' => 'Ảnh tạm (từ Excel)') as $k => $v) {
                echo '<option value="' . $k . '"' . selected($chon, $k, false) . '>' . $v . '</option>';
            }
            echo '</select>';
        }, 22);
        add_action('pre_get_posts', function ($q) {
            if (is_admin() && $q->is_main_query() && $q->get('post_type') === 'product' && !empty($_GET['ml_anh'])) {
                $mq = (array) $q->get('meta_query');
                if ($_GET['ml_anh'] === 'khong') {
                    $mq[] = array('relation' => 'OR',
                        array('key' => '_thumbnail_id', 'compare' => 'NOT EXISTS'),
                        array('key' => '_thumbnail_id', 'value' => array('', '0'), 'compare' => 'IN'));
                } else {
                    $mq[] = array('key' => ML_Nhap_Gia::META_ANH_TAM, 'value' => '1');
                    $mq[] = array('key' => '_thumbnail_id', 'value' => '0', 'compare' => '>', 'type' => 'NUMERIC');
                }
                $q->set('meta_query', $mq);
            }
            if ($q->is_main_query() && $q->get('post_type') === 'product' && !empty($_GET['ml_nhan'])) {
                $mq   = (array) $q->get('meta_query');
                $mq[] = array('key' => '_ml_nhan', 'value' => sanitize_key($_GET['ml_nhan']));
                $q->set('meta_query', $mq);
            }
        });
        add_action('wp_ajax_ml_bg_buoc', array(__CLASS__, 'buoc'));
    }

    public static function menu()
    {
        $hook = add_submenu_page('edit.php?post_type=product', 'Nhập bảng giá', 'Nhập bảng giá', self::QUYEN, self::TRANG, array(__CLASS__, 'trang'));
        add_action('admin_print_styles-' . $hook, function () {
            wp_enqueue_style('ml-bg-admin', plugins_url('assets/admin.css', ML_BG_DIR . '/minhlong-bang-gia.php'), array(), (string) filemtime(ML_BG_DIR . '/assets/admin.css'));
        });
        add_action('admin_print_scripts-' . $hook, function () {
            wp_enqueue_script('ml-bg-admin', plugins_url('assets/admin.js', ML_BG_DIR . '/minhlong-bang-gia.php'), array(), (string) filemtime(ML_BG_DIR . '/assets/admin.js'), true);
            wp_localize_script('ml-bg-admin', 'mlBg', array('ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('ml_bg_buoc')));
        });
    }

    /* =====================================================================
       Lưu trữ
       ===================================================================== */

    public static function thu_muc($con = '')
    {
        $goc = wp_upload_dir()['basedir'] . '/ml-bang-gia';
        if (!is_dir($goc)) {
            wp_mkdir_p($goc);
            file_put_contents("$goc/.htaccess", "Require all denied\nDeny from all\n");
            file_put_contents("$goc/index.php", "<?php // Silence is golden.\n");
        }
        if ($con !== '') {
            wp_mkdir_p("$goc/$con");
        }
        return $con === '' ? $goc : "$goc/$con";
    }

    private static function lan($id)
    {
        $l = get_option('ml_bg_lan_' . sanitize_key($id));
        return is_array($l) ? $l : null;
    }

    private static function luu_lan(array $l)
    {
        update_option('ml_bg_lan_' . $l['id'], $l, false);
    }

    private static function du_lieu($l)
    {
        return json_decode((string) file_get_contents(self::thu_muc($l['id']) . '/du-lieu.json'), true);
    }

    /* =====================================================================
       Bước 1: tải file lên → đọc → xem trước
       ===================================================================== */

    public static function tai_len()
    {
        if (!current_user_can(self::QUYEN)) {
            wp_die('Không có quyền.');
        }
        check_admin_referer('ml_bg_tai_len');
        @set_time_limit(300);

        $files = $_FILES['bang_gia'] ?? null;
        if (!$files || empty($files['name'][0])) {
            self::quay_lai('Chưa chọn file Excel nào.');
        }
        $id  = gmdate('Ymd-His') . '-' . strtolower(wp_generate_password(6, false));
        $dir = self::thu_muc($id);
        $bg  = new ML_Bang_Gia();
        $ten_file = array();
        $loi = array();
        foreach ($files['name'] as $i => $ten) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                $loi[] = "$ten: tải lên lỗi (mã {$files['error'][$i]}) — file có thể quá lớn so với giới hạn của host.";
                continue;
            }
            $ten = sanitize_file_name(wp_unslash($ten));
            if (strtolower(pathinfo($ten, PATHINFO_EXTENSION)) !== 'xlsx') {
                $loi[] = "$ten: chỉ nhận file .xlsx";
                continue;
            }
            $hang = ml_bg_hang_tu_ten_file($ten);
            if ($hang === '') {
                $loi[] = "$ten: không biết của hãng nào — tên file phải có tên hãng (HIKVISION, IMOU…)";
                continue;
            }
            $dich = "$dir/$ten";
            if (!move_uploaded_file($files['tmp_name'][$i], $dich)) {
                $loi[] = "$ten: không lưu được file";
                continue;
            }
            try {
                $bg->doc($dich, $hang, ml_bg_nguon_tu_ten_file($ten));
                $ten_file[] = $ten;
            } catch (Throwable $e) {
                $loi[] = "$ten: không đọc được (" . $e->getMessage() . ')';
            }
        }
        if (!$ten_file) {
            self::xoa_thu_muc($dir);
            self::quay_lai(implode('<br>', array_map('esc_html', $loi)) ?: 'Không có file hợp lệ.');
        }
        $bg->hoan_tat();
        file_put_contents("$dir/du-lieu.json", wp_json_encode($bg->xuat(), JSON_UNESCAPED_UNICODE));

        $n = new ML_Nhap_Gia($bg);
        $n->chay(false);   // chỉ tính trước
        $nguoi = wp_get_current_user();
        $l = array(
            'id' => $id, 'luc' => time(), 'nguoi' => $nguoi->display_name, 'files' => $ten_file, 'loi_file' => $loi,
            'trang_thai' => 'xem-truoc', 'buoc' => 'nhap', 'vi_tri' => 0, 'tong' => count($bg->items),
            'xem_truoc' => array(
                'thong_ke' => $n->thong_ke, 'tao' => $n->ds_tao, 'doi_gia' => $n->doi_gia, 'chua_ro_loai' => $n->ds_chua_ro_loai, 'giu_ten' => $n->ds_giu_ten,
                'canh_bao' => $bg->canh_bao, 'ngung_sx' => count(array_filter(array_column($bg->items, 'ngung_sx'))),
                'nhan' => array_count_values(array_filter(array_column($bg->items, 'nhan'))),
                'theo_danh_muc' => array_count_values(array_column($bg->items, 'danh_muc')),
            ),
            'thong_ke' => array(), 'hoan_tac' => array('tao' => array(), 'cu' => array()),
            'anh_hik' => false, 'anh_ds' => array(), 'anh_vi_tri' => 0, 'anh_ket_qua' => array('tai' => 0, 'gan' => 0, 'khong_thay' => 0),
        );
        self::luu_lan($l);
        $ds = array_values(array_diff((array) get_option(self::LICH_SU, array()), array($id)));
        array_unshift($ds, $id);
        foreach (array_slice($ds, self::GIU_LAI) as $cu) {   // dọn lần nhập quá cũ
            delete_option('ml_bg_lan_' . $cu);
            self::xoa_thu_muc(self::thu_muc() . '/' . $cu);
        }
        update_option(self::LICH_SU, array_slice($ds, 0, self::GIU_LAI), false);
        wp_safe_redirect(self::url(array('lan' => $id)));
        exit;
    }

    /** Tự dọn bản xem trước không xác nhận quá 1 ngày (xoá file Excel đã tải lên + dữ liệu). */
    private static function don_xem_truoc()
    {
        $ds  = (array) get_option(self::LICH_SU, array());
        $con = array();
        foreach ($ds as $id) {
            $l = self::lan($id);
            if ($l && $l['trang_thai'] === 'xem-truoc' && $l['luc'] < time() - DAY_IN_SECONDS) {
                delete_option('ml_bg_lan_' . $id);
                self::xoa_thu_muc(self::thu_muc() . '/' . $id);
                continue;
            }
            $con[] = $id;
        }
        if (count($con) !== count($ds)) {
            update_option(self::LICH_SU, $con, false);
        }
    }

    /** Huỷ một lần nhập chưa ghi (xoá file + bản xem trước). */
    public static function huy()
    {
        if (!current_user_can(self::QUYEN)) {
            wp_die('Không có quyền.');
        }
        $id = sanitize_key($_GET['lan'] ?? '');
        check_admin_referer('ml_bg_huy_' . $id);
        $l = self::lan($id);
        if ($l && $l['trang_thai'] === 'xem-truoc') {
            delete_option('ml_bg_lan_' . $id);
            self::xoa_thu_muc(self::thu_muc() . '/' . $id);
            update_option(self::LICH_SU, array_values(array_diff((array) get_option(self::LICH_SU, array()), array($id))), false);
        }
        wp_safe_redirect(self::url());
        exit;
    }

    /* =====================================================================
       Bước 2: nhập từng lô (gọi bằng AJAX từ trình duyệt)
       ===================================================================== */

    public static function buoc()
    {
        if (!current_user_can(self::QUYEN) || !check_ajax_referer('ml_bg_buoc', 'nonce', false)) {
            wp_send_json_error('Phiên làm việc hết hạn, tải lại trang rồi bấm "Tiếp tục".', 403);
        }
        @set_time_limit(300);
        $l = self::lan($_POST['lan'] ?? '');
        if (!$l || in_array($l['trang_thai'], array('xong', 'da-hoan-tac'), true)) {
            wp_send_json_error('Lần nhập không tồn tại hoặc đã xong.');
        }
        // Khoá: tránh 2 tab cùng xử lý một lần nhập
        $khoa = 'ml_bg_khoa_' . $l['id'];
        if (get_transient($khoa)) {
            wp_send_json_success(self::tien_do($l, 'Đang xử lý ở tab khác, chờ…'));
        }
        set_transient($khoa, 1, 120);
        try {
            if ($l['trang_thai'] === 'xem-truoc') {
                $l['trang_thai'] = 'dang-nhap';
                $l['anh_hik']    = !empty($_POST['anh_hik']);
                $l['bat_dau']    = time();
            }
            $bg = ML_Bang_Gia::nap(self::du_lieu($l));
            $n  = new ML_Nhap_Gia($bg, self::thu_muc('anh-that'));
            $msg = '';

            if ($l['buoc'] === 'nhap') {
                $ma = array_slice(array_keys($bg->items), $l['vi_tri'], self::LO_SP);
                wp_defer_term_counting(true);
                $n->xu_ly($ma, true);
                wp_defer_term_counting(false);
                $l['vi_tri'] += count($ma);
                $msg = "Đã nhập {$l['vi_tri']} / {$l['tong']} sản phẩm";
                if ($l['vi_tri'] >= $l['tong']) {
                    $l['buoc'] = 'hoan-tat';
                }
            } elseif ($l['buoc'] === 'hoan-tat') {
                $n->hoan_tat(true);
                wc_delete_product_transients();
                $msg = 'Đã cập nhật trang giải pháp';
                $l['buoc'] = 'lien-ket';
            } elseif ($l['buoc'] === 'lien-ket') {
                $co  = $n->gan_lien_ket(array_keys($bg->items));
                $msg = "Đã gắn link trang chính hãng cho $co sản phẩm";
                $l['buoc'] = $l['anh_hik'] ? 'anh' : 'xong';
                if ($l['anh_hik']) {
                    $l['anh_ds'] = array_values(array_filter(array_keys($bg->items), function ($ma) use ($bg) {
                        return in_array($bg->items[$ma]['hang'], array('Hikvision', 'IMOU'), true) && ML_Nhap_Gia::can_anh_that($ma);
                    }));
                }
            } elseif ($l['buoc'] === 'anh') {
                $ma   = array_slice($l['anh_ds'], $l['anh_vi_tri'], self::LO_ANH);
                $hik  = array_values(array_filter($ma, function ($m) use ($bg) {
                    return $bg->items[$m]['hang'] === 'Hikvision';
                }));
                $imou = array();
                foreach (array_diff($ma, $hik) as $m) {
                    $imou[$m] = array($bg->items[$m]['ten_goi'] ?? '', $bg->items[$m]['ten']);
                }
                foreach (array($hik ? (new ML_Anh_Hikvision(self::thu_muc('anh-that')))->tai($hik) : null, $imou ? (new ML_Anh_Imou(self::thu_muc('anh-that')))->tai($imou) : null) as $kq) {
                    if ($kq) {
                        $l['anh_ket_qua']['tai'] += $kq['tai'];
                        $l['anh_ket_qua']['khong_thay'] += $kq['khong_thay'];
                    }
                }
                foreach ($ma as $m) {
                    if ($n->gan_anh_that($m)) {
                        $l['anh_ket_qua']['gan']++;
                    }
                }
                $l['anh_vi_tri'] += count($ma);
                $msg = "Ảnh chính hãng: đã xét {$l['anh_vi_tri']} / " . count($l['anh_ds']) . ", gắn {$l['anh_ket_qua']['gan']}";
                if ($l['anh_vi_tri'] >= count($l['anh_ds'])) {
                    $l['buoc'] = 'xong';
                }
            }

            self::cong_thong_ke($l, $n);
            if ($l['buoc'] === 'xong') {
                $l['trang_thai'] = 'xong';
                $l['ket_thuc']   = time();
                $msg = 'Đã nhập xong.';
            }
            self::luu_lan($l);
        } catch (Throwable $e) {
            delete_transient($khoa);
            wp_send_json_error('Lỗi: ' . $e->getMessage() . ' — bấm "Tiếp tục" để thử lại lô này.');
        }
        delete_transient($khoa);
        wp_send_json_success(self::tien_do($l, $msg));
    }

    /** Cộng dồn thống kê + dữ liệu hoàn tác của lô vừa chạy. Giá / tình trạng cũ chỉ ghi lần đầu gặp sản phẩm. */
    private static function cong_thong_ke(array &$l, ML_Nhap_Gia $n)
    {
        foreach ($n->thong_ke as $k => $v) {
            $l['thong_ke'][$k] = ($l['thong_ke'][$k] ?? 0) + $v;
        }
        $l['hoan_tac']['tao'] = array_values(array_unique(array_merge($l['hoan_tac']['tao'], $n->hoan_tac['tao'])));
        $l['hoan_tac']['cu']  = $l['hoan_tac']['cu'] + $n->hoan_tac['cu'];   // + giữ giá trị đầu tiên
    }

    private static function tien_do(array $l, $msg)
    {
        $tong = $l['tong'] + 1 + ($l['anh_hik'] ? max(1, count($l['anh_ds'])) : 0);
        $da   = min($l['vi_tri'], $l['tong']) + ($l['buoc'] !== 'nhap' ? 1 : 0) + ($l['anh_hik'] ? $l['anh_vi_tri'] : 0);
        return array(
            'xong'     => $l['trang_thai'] === 'xong',
            'phan_tram' => $l['trang_thai'] === 'xong' ? 100 : (int) floor(100 * $da / max(1, $tong)),
            'thong_diep' => $msg,
            'thong_ke' => $l['thong_ke'],
        );
    }

    /* =====================================================================
       Hoàn tác lần nhập gần nhất
       ===================================================================== */

    public static function xu_ly_hoan_tac()
    {
        if (!current_user_can(self::QUYEN)) {
            wp_die('Không có quyền.');
        }
        $id = sanitize_key($_GET['lan'] ?? '');
        check_admin_referer('ml_bg_hoan_tac_' . $id);
        @set_time_limit(300);
        $l = self::lan($id);
        if (!$l || $l['trang_thai'] !== 'xong' || self::lan_xong_moi_nhat() !== $id) {
            self::quay_lai('Chỉ hoàn tác được lần nhập đã xong gần nhất.');
        }
        $kq = ML_Nhap_Gia::hoan_tac($l['hoan_tac']);
        wc_delete_product_transients();
        $l['trang_thai'] = 'da-hoan-tac';
        $l['hoan_tac_kq'] = $kq;
        $l['hoan_tac_luc'] = time();
        self::luu_lan($l);
        wp_safe_redirect(self::url(array('lan' => $id, 'da_hoan_tac' => 1)));
        exit;
    }

    private static function lan_xong_moi_nhat()
    {
        foreach ((array) get_option(self::LICH_SU, array()) as $id) {
            $l = self::lan($id);
            if ($l && in_array($l['trang_thai'], array('xong', 'da-hoan-tac', 'dang-nhap'), true)) {
                return $l['trang_thai'] === 'xong' ? $id : null;
            }
        }
        return null;
    }

    /* =====================================================================
       Giao diện
       ===================================================================== */

    public static function trang()
    {
        self::don_xem_truoc();
        echo '<div class="wrap ml-bg"><h1>Nhập bảng giá nhà cung cấp</h1>';
        if (!empty($_GET['phan_loai']) && ($kq = get_transient('ml_bg_phan_loai_' . get_current_user_id()))) {
            echo '<div class="notice notice-success"><p><strong>Đã phân loại camera:</strong> gán tự động ' . (int) $kq['gan'] . ', giữ loại gán tay ' . (int) $kq['tay'] . ', chưa rõ loại ' . (int) $kq['chua_ro'] . ($kq['chua_ro'] ? ' (<a href="' . esc_url(ML_Loai_Camera::url_chua_phan_loai()) . '">xem và gán loại</a>)' : '') . '.</p>';
            if ($kq['ds_chua_ro']) {
                echo '<details><summary>Camera chưa rõ loại</summary><ul>';
                foreach ($kq['ds_chua_ro'] as $ma => $ten) {
                    echo '<li><code>' . esc_html($ma) . '</code> ' . esc_html($ten) . '</li>';
                }
                echo '</ul></details>';
            }
            echo '</div>';
        }
        if (!empty($_GET['loi'])) {
            echo '<div class="notice notice-error"><p>' . wp_kses_post(wp_unslash(get_transient('ml_bg_loi_' . get_current_user_id()) ?: 'Có lỗi.')) . '</p></div>';
        }
        $l = !empty($_GET['lan']) ? self::lan($_GET['lan']) : null;
        if ($l) {
            self::trang_lan($l);
        } else {
            self::trang_tai_len();
        }
        self::bang_lich_su();
        echo '</div>';
    }

    private static function trang_tai_len()
    {
        $max = size_format(wp_max_upload_size());
        ?>
        <div class="ml-bg-card">
            <h2>1. Chọn file bảng giá</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" class="ml-bg-form">
                <?php wp_nonce_field('ml_bg_tai_len'); ?>
                <input type="hidden" name="action" value="ml_bg_tai_len">
                <input type="file" name="bang_gia[]" accept=".xlsx" multiple required>
                <p class="description">
                    Chọn một hoặc nhiều file <strong>.xlsx</strong> nhà cung cấp gửi (vd. Hikvision + IMOU cùng lúc).
                    <strong>Tên file phải có tên hãng</strong>, vd. <code>HIKVISION -T01-2027- ….xlsx</code>, <code>IMOU T01-2027- ….xlsx</code>.
                    Dung lượng tối đa mỗi lần: <?php echo esc_html($max); ?>.
                </p>
                <p><button class="button button-primary button-hero">Đọc file &amp; xem trước</button></p>
                <p class="description">Bước này <strong>chưa thay đổi gì trên web</strong>: chỉ đọc file và cho xem trước những gì sẽ thay đổi.</p>
            </form>
        </div>
        <div class="ml-bg-card">
            <h2>Phân loại camera</h2>
            <p>Gán lại "Loại camera" (bán cầu, thân, PTZ…) cho mọi camera trên web theo từ khoá ở
                <a href="<?php echo esc_url(admin_url('edit-tags.php?taxonomy=' . ML_Loai_Camera::TAX . '&post_type=product')); ?>">Sản phẩm → Loại camera</a>.
                Dùng sau khi thêm loại mới hoặc sửa từ khoá. Camera đã gán loại bằng tay thì giữ nguyên.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('ml_bg_phan_loai'); ?>
                <input type="hidden" name="action" value="ml_bg_phan_loai">
                <button class="button">Phân loại lại camera</button>
            </form>
        </div>
        <?php
    }

    private static function trang_lan(array $l)
    {
        $x  = $l['xem_truoc'];
        $tk = $x['thong_ke'];
        echo '<p><a href="' . esc_url(self::url()) . '">← Nhập file khác</a></p>';
        if (!empty($_GET['da_hoan_tac'])) {
            echo '<div class="notice notice-success"><p>Đã hoàn tác: trả giá / tình trạng cũ cho ' . (int) $l['hoan_tac_kq']['tra_gia'] . ' sản phẩm, chuyển ' . (int) $l['hoan_tac_kq']['xoa'] . ' sản phẩm mới tạo vào thùng rác.</p></div>';
        }
        foreach ((array) $l['loi_file'] as $loi) {
            echo '<div class="notice notice-warning"><p>' . esc_html($loi) . '</p></div>';
        }
        echo '<div class="ml-bg-card"><h2>' . ($l['trang_thai'] === 'xem-truoc' ? '2. Xem trước thay đổi' : 'Lần nhập ' . esc_html(wp_date('d/m/Y H:i', $l['luc']))) . '</h2>';
        echo '<p>File: <strong>' . esc_html(implode(', ', $l['files'])) . '</strong></p>';
        echo '<div class="ml-bg-so">';
        self::o_so($l['tong'], 'sản phẩm trong bảng giá', '', '#ml-bg-tat-ca', '');
        self::o_so($tk['tao'], 'sản phẩm mới', 'xanh', '#ml-bg-moi');
        self::o_so($tk['doi_gia'], 'đổi giá', 'cam', '#ml-bg-doi-gia');
        self::o_so($x['ngung_sx'], 'ẩn vì ngừng sản xuất', '', '#ml-bg-tat-ca', 'Ngừng SX');
        self::o_so($x['nhan']['sap-ve'] ?? 0, 'nhãn "Sắp về"', '', '#ml-bg-tat-ca', 'Sắp về');
        self::o_so($x['nhan']['ngung'] ?? 0, 'nhãn "Ngừng kinh doanh"', '', '#ml-bg-tat-ca', 'Ngừng kinh doanh');
        self::o_so($tk['giu_ten'], 'tên đã sửa tay (giữ nguyên)', '', isset($x['giu_ten']) ? '#ml-bg-giu-ten' : '');
        self::o_so($tk['chua_ro_loai'] ?? 0, 'camera chưa rõ loại', ($tk['chua_ro_loai'] ?? 0) ? 'cam' : '', '#ml-bg-chua-ro');
        echo '</div><p class="description">Bấm vào ô có số để xem danh sách; bấm mã sản phẩm để mở trang sửa sản phẩm đó.</p>';

        if ($x['doi_gia']) {
            echo '<details open id="ml-bg-doi-gia"><summary>Đổi giá (' . count($x['doi_gia']) . ')</summary><table class="widefat striped"><thead><tr><th>Mã</th><th>Giá cũ</th><th>Giá mới</th></tr></thead><tbody>';
            foreach ($x['doi_gia'] as $ma => $g) {
                echo '<tr><td>' . self::ma_html($ma) . '</td><td>' . esc_html(ML_Bang_Gia::vnd($g[0])) . '</td><td><strong>' . esc_html(ML_Bang_Gia::vnd($g[1])) . '</strong></td></tr>';
            }
            echo '</tbody></table></details>';
        }
        if ($x['tao']) {
            echo '<details id="ml-bg-moi"' . (count($x['tao']) <= 30 ? ' open' : '') . '><summary>Sản phẩm mới (' . count($x['tao']) . ')</summary><table class="widefat striped"><thead><tr><th>Mã</th><th>Tên trên web</th><th>Giá</th><th>Danh mục</th></tr></thead><tbody>';
            foreach ($x['tao'] as $ma => $t) {
                echo '<tr><td>' . self::ma_html($ma) . '</td><td>' . esc_html($t[0]) . '</td><td>' . esc_html(ML_Bang_Gia::vnd($t[1])) . '</td><td>' . esc_html($t[2]) . '</td></tr>';
            }
            echo '</tbody></table></details>';
        }
        if (!empty($x['chua_ro_loai'])) {
            echo '<details id="ml-bg-chua-ro"><summary>Camera chưa rõ loại (' . count($x['chua_ro_loai']) . '): nhập xong vào sản phẩm tích "Loại camera", hoặc thêm từ khoá ở Sản phẩm → Loại camera</summary><ul>';
            foreach ($x['chua_ro_loai'] as $ma => $ten) {
                echo '<li>' . self::ma_html($ma) . ' ' . esc_html($ten) . '</li>';
            }
            echo '</ul>';
            if ($l['trang_thai'] !== 'xem-truoc') {
                echo '<p><a class="button" href="' . esc_url(ML_Loai_Camera::url_chua_phan_loai()) . '" target="_blank">Mở trong danh sách sản phẩm (sửa nhanh được)</a></p>';
            }
            echo '</details>';
        }
        if (!empty($x['giu_ten'])) {
            echo '<details id="ml-bg-giu-ten"><summary>Tên đã sửa tay, giữ nguyên (' . count($x['giu_ten']) . ')</summary><ul>';
            foreach ($x['giu_ten'] as $ma => $ten) {
                echo '<li>' . self::ma_html($ma) . ' ' . esc_html($ten) . '</li>';
            }
            echo '</ul></details>';
        }
        if ($x['canh_bao']) {
            echo '<details open><summary>Cần xem lại (' . count($x['canh_bao']) . ')</summary><ul>';
            foreach ($x['canh_bao'] as $c) {
                echo '<li>' . esc_html($c) . '</li>';
            }
            echo '</ul></details>';
        }
        self::bang_tat_ca($l);
        echo '<p class="description">Lần nhập này không đổi: sản phẩm không có trong file, tên / mô tả / ảnh mà nhân viên đã sửa tay trong admin, link Shopee / TikTok.</p>';
        echo '</div>';

        if (in_array($l['trang_thai'], array('xem-truoc', 'dang-nhap'), true)) {
            $tiep = $l['trang_thai'] === 'dang-nhap';
            ?>
            <div class="ml-bg-card" id="ml-bg-chay" data-lan="<?php echo esc_attr($l['id']); ?>">
                <h2><?php echo $tiep ? 'Lần nhập đang dở' : '3. Xác nhận nhập'; ?></h2>
                <?php if (!$tiep) : ?>
                    <label><input type="checkbox" id="ml-bg-anh" checked> Tải <strong>ảnh chính hãng</strong> (hikvision.com, imou.com) cho sản phẩm còn ảnh tạm / chưa có ảnh — khoảng 2 giây / ảnh; không tìm thấy thì giữ ảnh trong Excel</label>
                    <p class="description">Nên tạo bản sao lưu trước (cPanel → JetBackup) nếu đây là lần nhập lớn. Sau khi nhập vẫn có thể bấm "Hoàn tác" để trả giá cũ.</p>
                <?php endif; ?>
                <p>
                    <button class="button button-primary button-hero" id="ml-bg-bat-dau"><?php echo $tiep ? 'Tiếp tục nhập' : 'Xác nhận nhập vào web'; ?></button>
                    <?php if (!$tiep) : ?>
                        <a class="button button-hero" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=ml_bg_huy&lan=' . $l['id']), 'ml_bg_huy_' . $l['id'])); ?>">Huỷ</a>
                    <?php endif; ?>
                </p>
                <div class="ml-bg-tien-do" hidden>
                    <div class="ml-bg-thanh"><span style="width:0%"></span></div>
                    <p class="ml-bg-trang-thai">Đang bắt đầu…</p>
                    <p class="description">Giữ trang này mở cho tới khi xong. Lỡ đóng thì mở lại lần nhập trong "Lịch sử" và bấm "Tiếp tục nhập".</p>
                </div>
            </div>
            <?php
        } else {
            self::ket_qua($l);
        }
    }

    private static function ket_qua(array $l)
    {
        $tk = $l['thong_ke'];
        echo '<div class="ml-bg-card"><h2>' . ($l['trang_thai'] === 'da-hoan-tac' ? 'Đã hoàn tác' : 'Kết quả') . '</h2><ul class="ml-bg-kq">';
        echo '<li>Tạo mới: <strong>' . (int) ($tk['tao'] ?? 0) . '</strong> · Cập nhật: <strong>' . (int) ($tk['cap_nhat'] ?? 0) . '</strong> (đổi giá ' . (int) ($tk['doi_gia'] ?? 0) . ')</li>';
        echo '<li>Ẩn vì ngừng sản xuất: ' . (int) ($tk['an_ngung_sx'] ?? 0) . '</li>';
        echo '<li>Ảnh: gắn mới ' . (int) ($tk['anh_moi'] ?? 0) . ', thay ảnh tạm bằng ảnh chính hãng ' . (int) ($tk['anh_thay'] ?? 0) . '</li>';
        if ($l['anh_hik']) {
            echo '<li>Ảnh chính hãng: tải ' . (int) $l['anh_ket_qua']['tai'] . ' · không có trên trang hãng ' . (int) $l['anh_ket_qua']['khong_thay'] . '</li>';
        }
        if (!empty($l['ket_thuc']) && !empty($l['bat_dau'])) {
            echo '<li>Thời gian: ' . esc_html(human_time_diff($l['bat_dau'], $l['ket_thuc'])) . '</li>';
        }
        echo '</ul>';
        if ($l['trang_thai'] === 'xong' && self::lan_xong_moi_nhat() === $l['id']) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=ml_bg_hoan_tac&lan=' . $l['id']), 'ml_bg_hoan_tac_' . $l['id']);
            echo '<p><a class="button" href="' . esc_url($url) . '" onclick="return confirm(\'Trả lại giá / tình trạng cũ cho các sản phẩm bị cập nhật và chuyển sản phẩm mới tạo vào thùng rác?\')">Hoàn tác lần nhập này</a> ';
            echo '<span class="description">Trả giá / tình trạng cũ, bỏ sản phẩm mới tạo. Tên, mô tả, ảnh đã đổi thì giữ nguyên.</span></p>';
        }
        echo '<p><a class="button button-primary" href="' . esc_url(admin_url('edit.php?post_type=product')) . '">Xem danh sách sản phẩm</a> <a class="button" href="' . esc_url(home_url('/san-pham/')) . '" target="_blank">Xem trên web ↗</a></p></div>';
    }

    private static function bang_lich_su()
    {
        $ds = (array) get_option(self::LICH_SU, array());
        if (!$ds) {
            return;
        }
        $nhan = array('xem-truoc' => 'Chưa nhập (xem trước)', 'dang-nhap' => 'Đang dở', 'xong' => 'Đã nhập', 'da-hoan-tac' => 'Đã hoàn tác');
        echo '<div class="ml-bg-card"><h2>Lịch sử</h2><p class="description">Bản xem trước không bấm "Xác nhận nhập" sẽ tự xoá sau 1 ngày.</p><table class="widefat striped"><thead><tr><th>Thời gian</th><th>Người nhập</th><th>File</th><th>Kết quả</th><th>Trạng thái</th></tr></thead><tbody>';
        foreach ($ds as $id) {
            $l = self::lan($id);
            if (!$l) {
                continue;
            }
            $tk = $l['trang_thai'] === 'xem-truoc' ? $l['xem_truoc']['thong_ke'] : $l['thong_ke'];
            echo '<tr><td><a href="' . esc_url(self::url(array('lan' => $id))) . '">' . esc_html(wp_date('d/m/Y H:i', $l['luc'])) . '</a></td>';
            echo '<td>' . esc_html($l['nguoi']) . '</td><td>' . esc_html(implode(', ', $l['files'])) . '</td>';
            echo '<td>mới ' . (int) ($tk['tao'] ?? 0) . ' · đổi giá ' . (int) ($tk['doi_gia'] ?? 0) . ' · ngừng SX ' . (int) ($tk['an_ngung_sx'] ?? 0) . '</td>';
            echo '<td>' . esc_html($nhan[$l['trang_thai']] ?? $l['trang_thai']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    /** Danh sách sản phẩm trong file (từ dữ liệu đã đọc): mã => mảng cột cho bảng / CSV. */
    private static function dong_tat_ca(array $l)
    {
        $d    = self::du_lieu($l);
        $x    = $l['xem_truoc'];
        $nhan = array('sap-ve' => 'Sắp về', 'ngung' => 'Ngừng kinh doanh');
        $out  = array();
        foreach ((array) ($d['items'] ?? array()) as $ma => $sp) {
            $thay = isset($x['tao'][$ma]) ? 'Mới' : (isset($x['doi_gia'][$ma]) ? 'Đổi giá: ' . ML_Bang_Gia::vnd($x['doi_gia'][$ma][0]) . ' → ' . ML_Bang_Gia::vnd($x['doi_gia'][$ma][1]) : '');
            $out[$ma] = array(
                'ma' => $ma, 'ten' => $sp['ten'], 'hang' => $sp['hang'], 'gia' => ML_Bang_Gia::vnd($sp['gia']),
                'danh_muc' => $sp['danh_muc'], 'nhan' => $nhan[$sp['nhan'] ?? ''] ?? '', 'ngung_sx' => $sp['ngung_sx'] ? 'Ngừng SX' : '',
                'anh_excel' => !empty($sp['anh']) ? 'Có' : '', 'thay_doi' => $thay, 'sheet' => $sp['sheet'],
            );
        }
        return $out;
    }

    /** Bảng "Toàn bộ sản phẩm trong file" (thu gọn, có ô tìm) + nút tải CSV. */
    private static function bang_tat_ca(array $l)
    {
        $ds = self::dong_tat_ca($l);
        if (!$ds) {
            return;
        }
        $csv = wp_nonce_url(admin_url('admin-post.php?action=ml_bg_tai_csv&lan=' . $l['id']), 'ml_bg_tai_csv_' . $l['id']);
        echo '<details class="ml-bg-tat-ca" id="ml-bg-tat-ca"><summary>Toàn bộ sản phẩm trong file (' . count($ds) . ')</summary>';
        echo '<p class="ml-bg-cong-cu"><input type="search" class="regular-text" placeholder="Tìm theo mã, tên, danh mục…" data-loc="#ml-bg-bang"> ';
        echo '<a class="button" href="' . esc_url($csv) . '">Tải bảng xem trước (Excel / CSV)</a></p>';
        echo '<div class="ml-bg-cuon"><table class="widefat striped" id="ml-bg-bang"><thead><tr><th>Mã</th><th>Tên trên web</th><th>Giá</th><th>Danh mục</th><th>Nhãn</th><th>Ảnh Excel</th><th>Thay đổi</th></tr></thead><tbody>';
        foreach ($ds as $r) {
            echo '<tr><td>' . self::ma_html($r['ma']) . '</td><td>' . esc_html($r['ten']) . '</td><td>' . esc_html($r['gia']) . '</td><td>' . esc_html($r['danh_muc']) . '</td>';
            echo '<td>' . esc_html(trim($r['nhan'] . ' ' . $r['ngung_sx'])) . '</td><td>' . esc_html($r['anh_excel']) . '</td><td>' . esc_html($r['thay_doi']) . '</td></tr>';
        }
        echo '</tbody></table></div></details>';
    }

    /** Tải bảng xem trước dạng CSV (UTF-8 có BOM để Excel mở đúng tiếng Việt). */
    public static function tai_csv()
    {
        if (!current_user_can(self::QUYEN)) {
            wp_die('Không có quyền.');
        }
        $id = sanitize_key($_GET['lan'] ?? '');
        check_admin_referer('ml_bg_tai_csv_' . $id);
        $l = self::lan($id);
        if (!$l) {
            wp_die('Không tìm thấy lần nhập.');
        }
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="xem-truoc-bang-gia-' . $id . '.csv"');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, array('Mã', 'Tên trên web', 'Hãng', 'Giá', 'Danh mục', 'Nhãn', 'Ngừng SX', 'Ảnh Excel', 'Thay đổi', 'Sheet'));
        foreach (self::dong_tat_ca($l) as $r) {
            fputcsv($f, array($r['ma'], $r['ten'], $r['hang'], $r['gia'], $r['danh_muc'], $r['nhan'], $r['ngung_sx'], $r['anh_excel'], $r['thay_doi'], $r['sheet']));
        }
        fclose($f);
        exit;
    }

    /** Nút "Phân loại lại camera". */
    public static function phan_loai()
    {
        if (!current_user_can(self::QUYEN)) {
            wp_die('Không có quyền.');
        }
        check_admin_referer('ml_bg_phan_loai');
        set_transient('ml_bg_phan_loai_' . get_current_user_id(), ML_Loai_Camera::phan_loai_lai(), HOUR_IN_SECONDS);
        wp_safe_redirect(self::url(array('phan_loai' => 1)));
        exit;
    }

    /** Ô số; có $toi (#id phần bên dưới) và số > 0 thì bấm được (mở phần đó, $tim = lọc sẵn bảng toàn bộ). */
    private static function o_so($so, $nhan, $mau = '', $toi = '', $tim = null)
    {
        $the = $toi && $so ? 'a href="' . esc_attr($toi) . '"' . ($tim !== null ? ' data-tim="' . esc_attr($tim) . '"' : '') : 'div';
        echo '<' . $the . ' class="ml-bg-o ' . esc_attr($mau) . '"><strong>' . (int) $so . '</strong><span>' . esc_html($nhan) . '</span></' . strtok($the, ' ') . '>';
    }

    /** Mã sản phẩm: link mở trang sửa sản phẩm (tab mới) nếu sản phẩm đã có trên web. */
    private static function ma_html($ma)
    {
        static $ids = null;
        if ($ids === null) {
            global $wpdb;
            $ids = array();
            foreach ($wpdb->get_results("SELECT pm.meta_value AS ma, pm.post_id AS id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' AND p.post_status <> 'trash' WHERE pm.meta_key = '_sku' AND pm.meta_value <> ''") as $r) {
                $ids[$r->ma] = (int) $r->id;
            }
        }
        $code = '<code>' . esc_html($ma) . '</code>';
        return isset($ids[$ma]) ? '<a href="' . esc_url(admin_url('post.php?action=edit&post=' . $ids[$ma])) . '" target="_blank" title="Mở trang sửa sản phẩm">' . $code . '</a>' : $code;
    }

    /* ---------- tiện ích ---------- */

    private static function url(array $them = array())
    {
        return add_query_arg(array_merge(array('post_type' => 'product', 'page' => self::TRANG), $them), admin_url('edit.php'));
    }

    private static function quay_lai($loi)
    {
        set_transient('ml_bg_loi_' . get_current_user_id(), $loi, 300);
        wp_safe_redirect(self::url(array('loi' => 1)));
        exit;
    }

    private static function xoa_thu_muc($dir)
    {
        if (!is_dir($dir) || strpos(realpath($dir), realpath(self::thu_muc())) !== 0) {
            return;   // chỉ xoá trong uploads/ml-bang-gia
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
