<?php
/**
 * Lệnh WP-CLI: wp ml-gia …
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Bang_Gia_CLI
{
    /**
     * Đọc các file bảng giá và xuất bảng xem trước (CSV). KHÔNG ghi gì vào web.
     *
     * ## OPTIONS
     *
     * <file>...
     * : Các file .xlsx của nhà cung cấp.
     *
     * [--ra=<thu-muc>]
     * : Thư mục ghi kết quả xem trước (CSV + ảnh). Mặc định: cạnh file Excel, thư mục "xem-truoc".
     *
     * ## EXAMPLES
     *
     *     wp ml-gia xem-truoc /excel/HIKVISION*.xlsx /excel/IMOU*.xlsx
     *
     * @subcommand xem-truoc
     */
    public function xem_truoc($args, $assoc)
    {
        $bg = new ML_Bang_Gia();
        foreach ($args as $file) {
            $hang = ml_bg_hang_tu_ten_file($file);
            if ($hang === '') {
                WP_CLI::warning('Không đoán được hãng từ tên file, bỏ qua: ' . basename($file));
                continue;
            }
            WP_CLI::log("Đọc $hang: " . basename($file));
            $bg->doc($file, $hang, ml_bg_nguon_tu_ten_file($file));
        }
        $bg->hoan_tat();

        $ra = rtrim($assoc['ra'] ?? dirname($args[0]) . '/xem-truoc', '/');
        if (!is_dir($ra . '/anh') && !mkdir($ra . '/anh', 0777, true)) {
            WP_CLI::error("Không tạo được thư mục $ra");
        }

        // Bảng sản phẩm (UTF-8 có BOM để Excel mở đúng tiếng Việt)
        $csv = fopen("$ra/san-pham.csv", 'w');
        fwrite($csv, "\xEF\xBB\xBF");
        fputcsv($csv, array('Mã', 'Tên trên web', 'Hãng', 'Danh mục', 'Giá', 'Giá số lượng', 'Nhãn', 'Bảo hành', 'Ngừng SX', 'Ảnh', 'Cỡ ảnh', 'Sheet', 'Dòng Excel', 'Dòng sản phẩm', 'Dòng đầu mô tả', 'Số dòng thông số'));
        $dem = array('sp' => 0, 'co_gia' => 0, 'co_anh' => 0, 'anh_nho' => 0);
        $theo_dm = array();
        foreach ($this->sap_xep($bg->items) as $sp) {
            $anh = $co = '';
            if ($sp['anh']) {
                $bytes = $sp['anh']['file']->file_bytes($sp['anh']['path']);
                $ext   = strtolower(pathinfo($sp['anh']['path'], PATHINFO_EXTENSION));
                $anh   = preg_replace('/[^A-Za-z0-9\-_.]/', '_', $sp['ma']) . '.' . $ext;
                file_put_contents("$ra/anh/$anh", $bytes);
                $kt = @getimagesizefromstring($bytes);
                if ($kt) {
                    $co = $kt[0] . 'x' . $kt[1];
                    $dem['anh_nho'] += max($kt[0], $kt[1]) < 500 ? 1 : 0;
                }
                $dem['co_anh']++;
            }
            fputcsv($csv, array(
                $sp['ma'], $sp['ten'], $sp['hang'], $sp['danh_muc'],
                $sp['gia'] ?? 'Liên hệ', $sp['gia_so_luong'] ?? '',
                array('ngung' => 'Ngừng kinh doanh', 'sap-ve' => 'Sắp về')[$sp['nhan']] ?? '', $sp['bao_hanh'],
                $sp['ngung_sx'] ? (is_string($sp['ngung_sx']) ? 'Thay bằng ' . $sp['ngung_sx'] : 'Có') : '',
                $anh, $co, $sp['sheet'] . (!empty($sp['cung_o']) ? ' (+' . implode(', ', $sp['cung_o']) . ')' : ''),
                $sp['dong_excel'], $sp['dong'], $sp['dong_dau'], count($sp['thong_so']),
            ));
            $dem['sp']++;
            $dem['co_gia'] += $sp['gia'] !== null ? 1 : 0;
            $theo_dm[$sp['danh_muc']] = ($theo_dm[$sp['danh_muc']] ?? 0) + 1;
        }
        fclose($csv);

        // Trang giải pháp
        $csv = fopen("$ra/giai-phap.csv", 'w');
        fwrite($csv, "\xEF\xBB\xBF");
        fputcsv($csv, array('Trang', 'Hệ thống', 'Mã', 'Có trong bảng giá', 'Tính năng (dòng đầu)'));
        foreach ($bg->giai_phap as $trang => $ds) {
            foreach ($ds as $tb) {
                fputcsv($csv, array($trang, $tb['he_thong'], $tb['ma'], isset($bg->items[$tb['ma']]) ? 'Có' : 'Chưa — sẽ tạo giá Liên hệ', ML_Bang_Gia::tach_dong($tb['tinh_nang'])[0] ?? ''));
            }
        }
        fclose($csv);

        file_put_contents("$ra/canh-bao.txt", "\xEF\xBB\xBF" . implode("\n", $bg->canh_bao) . "\n");

        WP_CLI::log('');
        WP_CLI::log(sprintf('Sản phẩm: %d (có giá %d, "Liên hệ" %d) · có ảnh %d (ảnh nhỏ < 500px: %d)', $dem['sp'], $dem['co_gia'], $dem['sp'] - $dem['co_gia'], $dem['co_anh'], $dem['anh_nho']));
        WP_CLI::log('Mã ngừng SX trong danh sách: ' . count($bg->ngung_sx) . ' · trùng với hàng đang bán: ' . count(array_filter($bg->items, fn($s) => $s['ngung_sx'])));
        WP_CLI::log('Trang giải pháp: ' . implode(', ', array_map(fn($k, $v) => "$k (" . count($v) . ' thiết bị)', array_keys($bg->giai_phap), $bg->giai_phap)));
        ksort($theo_dm);
        foreach ($theo_dm as $dm => $n) {
            WP_CLI::log(sprintf('  %-40s %d', $dm, $n));
        }
        WP_CLI::log('Cảnh báo: ' . count($bg->canh_bao) . " (xem $ra/canh-bao.txt)");
        WP_CLI::success("Đã xuất xem trước vào $ra (san-pham.csv, giai-phap.csv, anh/)");
    }

    /**
     * Nhập bảng giá vào web. Mặc định chỉ TÍNH TRƯỚC thay đổi; thêm --xac-nhan mới ghi.
     *
     * ## OPTIONS
     *
     * <file>...
     * : Các file .xlsx của nhà cung cấp.
     *
     * [--xac-nhan]
     * : Ghi thật vào web.
     *
     * [--xoa-hang-mau]
     * : Xoá sản phẩm mẫu (không do bộ nhập quản lý) + danh mục / thương hiệu rỗng trước khi nhập.
     *
     * [--anh-that=<thu-muc>]
     * : Thư mục ảnh thật, tên file = mã sản phẩm (vd. IPC-A32EP-L.jpg). Ưu tiên hơn ảnh trong Excel.
     *
     * ## EXAMPLES
     *
     *     wp ml-gia nhap /excel/HIKVISION*.xlsx /excel/IMOU*.xlsx
     *     wp ml-gia nhap /excel/*.xlsx --xoa-hang-mau --xac-nhan
     */
    public function nhap($args, $assoc)
    {
        $ghi = !empty($assoc['xac-nhan']);
        $bg  = new ML_Bang_Gia();
        foreach ($args as $file) {
            $hang = ml_bg_hang_tu_ten_file($file);
            if ($hang !== '') {
                $bg->doc($file, $hang, ml_bg_nguon_tu_ten_file($file));
            }
        }
        $bg->hoan_tat();
        $log = function ($s) {
            WP_CLI::log($s);
        };

        if (!empty($assoc['xoa-hang-mau'])) {
            $kq = ML_Nhap_Gia::don_hang_mau($ghi, $log);
            if (!$ghi) {
                WP_CLI::log("Sẽ xoá {$kq['san_pham']} sản phẩm mẫu (+ ảnh riêng, danh mục / thương hiệu rỗng)");
            }
        }

        if ($ghi) {
            wp_defer_term_counting(true);
        }
        $n = new ML_Nhap_Gia($bg, $assoc['anh-that'] ?? null, $ghi ? $log : null);
        $n->chay($ghi);
        if ($ghi) {
            WP_CLI::log('Link trang chính hãng: ' . $n->gan_lien_ket(array_keys($bg->items)) . ' sản phẩm');
            wp_defer_term_counting(false);
            // Trang chủ: các khối sản phẩm theo danh mục mới
            set_theme_mod('ml_home_cats', 'camera-quan-sat, dau-ghi-hinh, thiet-bi-mang, phu-kien');
            wc_delete_product_transients();
            flush_rewrite_rules();
        }

        $t = $n->thong_ke;
        WP_CLI::log('');
        WP_CLI::log(($ghi ? 'ĐÃ GHI' : 'XEM TRƯỚC (chưa ghi gì)') . ':');
        WP_CLI::log("  Tạo mới: {$t['tao']} · Cập nhật: {$t['cap_nhat']} (đổi giá {$t['doi_gia']}, giữ tên đã sửa tay {$t['giu_ten']})");
        WP_CLI::log("  Ẩn vì ngừng sản xuất: {$t['an_ngung_sx']} (sản phẩm không có trong bảng giá: để nguyên)");
        if ($ghi) {
            WP_CLI::log("  Ảnh: gắn mới {$t['anh_moi']}, thay ảnh tạm bằng ảnh thật {$t['anh_thay']}");
        }
        foreach (array_slice($n->doi_gia, 0, 15, true) as $ma => $g) {
            WP_CLI::log("    $ma: " . ML_Bang_Gia::vnd($g[0]) . ' → ' . ML_Bang_Gia::vnd($g[1]));
        }
        $ghi ? WP_CLI::success('Đã nhập xong.') : WP_CLI::log('Chạy lại với --xac-nhan để ghi.');
    }

    /**
     * Tải ảnh chính hãng (hikvision.com theo mã, imou.com theo dòng sản phẩm) cho các mã trong bảng giá
     * (ảnh đã có thì bỏ qua; không tìm thấy thì giữ ảnh trong Excel).
     * Sau đó chạy: wp ml-gia nhap … --anh-that=<thư mục> --xac-nhan để thay ảnh tạm.
     *
     * ## OPTIONS
     *
     * <file>...
     * : Các file bảng giá .xlsx (lấy danh sách mã Hikvision).
     *
     * [--ra=<thu-muc>]
     * : Thư mục lưu ảnh. Mặc định: thư mục "anh-that" cạnh file Excel.
     *
     * [--gioi-han=<so>]
     * : Chỉ tải tối đa từng này ảnh (để thử).
     *
     * @subcommand anh-hikvision
     * @alias anh-hang
     */
    public function anh_hikvision($args, $assoc)
    {
        $bg = new ML_Bang_Gia();
        foreach ($args as $file) {
            $hang = ml_bg_hang_tu_ten_file($file);
            if ($hang !== '') {
                $bg->doc($file, $hang, ml_bg_nguon_tu_ten_file($file));
            }
        }
        $ma = array_keys(array_filter($bg->items, function ($sp) {
            return $sp['hang'] === 'Hikvision';
        }));
        // Thiết bị trong trang giải pháp cũng cần ảnh
        foreach ($bg->giai_phap as $ds) {
            foreach ($ds as $tb) {
                $ma[] = $tb['ma'];
            }
        }
        $ma = array_values(array_unique($ma));
        $ra = $assoc['ra'] ?? dirname($args[0]) . '/anh-that';
        WP_CLI::log(count($ma) . " mã Hikvision → $ra (chờ 1 giây giữa các lần tải)");
        $kq = (new ML_Anh_Hikvision($ra, function ($s) {
            WP_CLI::log($s);
        }))->tai($ma, (int) ($assoc['gioi-han'] ?? 0));
        WP_CLI::log("Hikvision — đã có: {$kq['da_co']} · tải mới: {$kq['tai']} · không thấy trên trang hãng: {$kq['khong_thay']} · lỗi: {$kq['loi']}");
        $imou = array();
        foreach ($bg->items as $m => $sp) {
            if ($sp['hang'] === 'IMOU') {
                $imou[$m] = array($sp['ten_goi'] ?? '', $sp['ten']);
            }
        }
        $ki = (new ML_Anh_Imou($ra))->tai($imou);
        WP_CLI::log("IMOU — đã có: {$ki['da_co']} · tải mới: {$ki['tai']} · không thấy (giữ ảnh Excel): {$ki['khong_thay']} · lỗi: {$ki['loi']}");
        $kq['khong_thay_ma'] = array_merge($kq['khong_thay_ma'], $ki['khong_thay_ma']);
        file_put_contents("$ra/khong-thay.txt", implode("\n", $kq['khong_thay_ma']) . "\n");
        WP_CLI::success("Danh sách mã không thấy ảnh: $ra/khong-thay.txt");
    }

    /**
     * Gom nguồn để viết mô tả (thông số Excel + link trang hãng + tính năng nổi bật trên trang hãng)
     * → <ra>/nguon.json; đồng thời gắn link trang chính hãng vào sản phẩm (meta _ml_link_hang).
     *
     * ## OPTIONS
     *
     * <file>...
     * : Các file bảng giá .xlsx.
     *
     * [--ra=<thu-muc>]
     * : Thư mục kết quả. Mặc định: "mo-ta" cạnh file Excel.
     *
     * @subcommand nguon-mo-ta
     */
    public function nguon_mo_ta($args, $assoc)
    {
        $bg = new ML_Bang_Gia();
        foreach ($args as $file) {
            $hang = ml_bg_hang_tu_ten_file($file);
            if ($hang !== '') {
                $bg->doc($file, $hang, ml_bg_nguon_tu_ten_file($file));
            }
        }
        $goc = dirname($args[0]);
        $ra  = $assoc['ra'] ?? $goc . '/mo-ta';
        $log = function ($s) {
            WP_CLI::log($s);
        };
        $ds = (new ML_Nguon_Mo_Ta($ra, $goc . '/anh-that', $log))->gom($bg);
        file_put_contents("$ra/nguon.json", wp_json_encode(array_values($ds), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $link = $tn = 0;
        foreach ($ds as $ma => $n) {
            $id = wc_get_product_id_by_sku($ma);
            if ($id) {
                update_post_meta($id, '_ml_link_hang', $n['link_hang']);
            }
            $link += $n['link_hang'] !== '' ? 1 : 0;
            $tn   += $n['tinh_nang_hang'] ? 1 : 0;
        }
        WP_CLI::success(count($ds) . " sản phẩm · có link trang hãng: $link · có tính năng từ trang hãng: $tn → $ra/nguon.json");
    }

    /**
     * Gắn bài mô tả đã viết vào sản phẩm: mỗi file <mã>.html trong thư mục (tên file như ảnh: "/" → "_").
     * Thông số kỹ thuật lấy từ nguon.json (Excel) và nối vào cuối bài. Mô tả đã sửa tay thì bỏ qua.
     *
     * ## OPTIONS
     *
     * <thu-muc>
     * : Thư mục chứa nguon.json và thư mục viet/ (các file <mã>.html).
     *
     * [--ghi-de]
     * : Ghi đè cả mô tả đã bị sửa tay.
     *
     * @subcommand mo-ta
     */
    public function mo_ta($args, $assoc)
    {
        $thu_muc = rtrim($args[0], '/');
        $nguon   = json_decode((string) file_get_contents("$thu_muc/nguon.json"), true);
        if (!$nguon) {
            WP_CLI::error("Không đọc được $thu_muc/nguon.json (chạy wp ml-gia nguon-mo-ta trước)");
        }
        $kq = array('ok' => 0, 'sua-tay' => 0, 'khong-co-sp' => 0, 'chua-viet' => 0);
        foreach ($nguon as $n) {
            $f = "$thu_muc/viet/" . ML_Anh_Hikvision::ten_file($n['ma']) . '.html';
            if (!is_file($f)) {
                $kq['chua-viet']++;
                continue;
            }
            $kq[ML_Nhap_Gia::gan_mo_ta($n['ma'], file_get_contents($f), $n['thong_so_excel'], !empty($assoc['ghi-de']))]++;
        }
        WP_CLI::success("Đã gắn {$kq['ok']} · bỏ qua vì đã sửa tay {$kq['sua-tay']} · chưa viết {$kq['chua-viet']} · không có sản phẩm {$kq['khong-co-sp']}");
    }

    /** Sắp theo danh mục rồi theo thứ tự trong file. */
    private function sap_xep(array $items)
    {
        uasort($items, function ($a, $b) {
            return array($a['danh_muc'], $a['sheet'], $a['dong_excel']) <=> array($b['danh_muc'], $b['sheet'], $b['dong_excel']);
        });
        return $items;
    }
}
