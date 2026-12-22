<?php
/**
 * Chuyển file bảng giá nhà cung cấp (Excel) → danh sách sản phẩm chuẩn.
 * Không ghi gì vào web: chỉ đọc và trả về dữ liệu để xem trước / nhập.
 *
 * Nhận diện bảng theo CHỮ trong dòng tiêu đề (không theo vị trí cột),
 * vì mỗi sheet / mỗi hãng / mỗi tháng có thể xê dịch cột.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Bang_Gia
{
    /** Kết quả */
    public $items    = array();   // mã (chuẩn hoá) => sản phẩm
    public $ngung_sx = array();   // mã ngừng sản xuất => mã thay thế
    public $giai_phap = array();  // tên sheet giải pháp => danh sách thiết bị
    public $canh_bao = array();   // các điểm cần người duyệt xem

    private $gia_thong_bao = array();   // mã => giá mới theo sheet THÔNG BÁO

    /** Sheet chỉ là thông tin, bỏ qua. */
    const BO_QUA = array('tin moi', 'tin mới', 'khuyến cáo bảo hành');

    /**
     * Danh mục theo tên sheet (chữ thường, không dấu cách thừa).
     * Mỗi mục: đường dẫn danh mục "Cha > Con".
     */
    const DANH_MUC_SHEET = array(
        'loa'          => 'Phụ kiện > Loa',
        'cam tvi'      => 'Camera quan sát > Camera TVI',
        'dvr'          => 'Đầu ghi hình > Đầu ghi DVR',
        'cam1- ipc'    => 'Camera quan sát > Camera IP',
        'cam ip'       => 'Camera quan sát > Camera IP',
        'cam ip - hun' => 'Camera quan sát > Camera IP',
        'wifi camera'  => 'Camera quan sát > Camera Wifi',
        'nvr'          => 'Đầu ghi hình > Đầu ghi NVR',
        'switch'       => 'Thiết bị mạng > Switch',
        'router wifi'  => 'Thiết bị mạng > Router Wifi',
        'cáp mạng'     => 'Phụ kiện > Cáp mạng',
        'báo giá imou' => 'Camera quan sát > Camera Wifi',
        'imou poe'     => 'Camera quan sát > Camera IP',
    );

    /** Danh mục theo dòng đầu mô tả (ưu tiên hơn theo sheet): phụ kiện lẫn trong sheet camera… */
    const DANH_MUC_MO_TA = array(
        '/^(bộ chia nguồn|adaptor|adapter|nguồn)/iu'                 => 'Phụ kiện > Nguồn',
        '/^(thẻ nhớ)/iu'                                             => 'Phụ kiện > Thẻ nhớ',
        '/^(switch)/iu'                                              => 'Thiết bị mạng > Switch',
        '/^(bàn điều khiển|bàn phím điều khiển)/iu'                  => 'Phụ kiện > Bàn điều khiển',
        '/^(chân đế|giá đỡ|chân treo)/iu'                            => 'Phụ kiện > Chân đế',
        '/^(bộ thu phát|bộ bắn|access point|bộ phát wifi)/iu'        => 'Thiết bị mạng > Thiết bị Wifi',
    );

    /**
     * @param string $file   đường dẫn file .xlsx
     * @param string $hang   hãng mặc định của file (Hikvision, IMOU…)
     * @param string $nguon  ghi chú nguồn, vd. "LHVN 12/2026"
     */
    public function doc($file, $hang, $nguon)
    {
        $x = new ML_Xlsx($file);
        foreach ($x->sheet_names() as $sheet) {
            $key = self::khoa($sheet);
            if (in_array($key, self::BO_QUA, true)) {
                continue;
            }
            $rows = $x->rows($sheet);
            if (strpos($key, 'ngừng') !== false) {
                $this->doc_ngung_sx($rows);
            } elseif (strpos($key, 'giải pháp') === 0) {
                $this->doc_giai_phap($sheet, $rows, $hang);
            } elseif ($key === 'thông báo') {
                $this->doc_thong_bao($rows);
            } elseif ($key === 'cáp mạng') {
                $this->doc_cap_mang($x, $sheet, $rows, $hang, $nguon);
            } else {
                $this->doc_bang($x, $sheet, $rows, $hang, $nguon);
            }
        }
        return $this;
    }

    /** Dữ liệu đã đọc → mảng lưu được (JSON): ảnh chỉ giữ đường dẫn file Excel + vị trí trong file. */
    public function xuat()
    {
        $items = $this->items;
        foreach ($items as &$sp) {
            if ($sp['anh']) {
                unset($sp['anh']['file']);
            }
        }
        return array('items' => $items, 'giai_phap' => $this->giai_phap, 'ngung_sx' => $this->ngung_sx, 'canh_bao' => $this->canh_bao);
    }

    /** Nạp lại từ xuat(); file Excel chỉ mở (chế độ lấy ảnh) khi cần. */
    public static function nap(array $d)
    {
        $bg = new self();
        $mo = array();
        foreach ($d['items'] as $ma => $sp) {
            if (!empty($sp['anh']['xlsx'])) {
                $f = $sp['anh']['xlsx'];
                if (!isset($mo[$f]) && is_file($f)) {
                    $mo[$f] = new ML_Xlsx($f, true);
                }
                $sp['anh'] = isset($mo[$f]) ? $sp['anh'] + array('file' => $mo[$f]) : null;
            }
            $bg->items[$ma] = $sp;
        }
        $bg->giai_phap = $d['giai_phap'];
        $bg->ngung_sx  = $d['ngung_sx'];
        $bg->canh_bao  = $d['canh_bao'];
        return $bg;
    }

    /** Sau khi đọc hết các file: đối chiếu giá THÔNG BÁO, đánh dấu mã ngừng SX. */
    public function hoan_tat()
    {
        foreach ($this->gia_thong_bao as $ma => $gia) {
            if (!isset($this->items[$ma])) {
                $this->canh_bao[] = "THÔNG BÁO đổi giá $ma → " . self::vnd($gia) . ' nhưng không thấy mã này trong bảng giá';
            } elseif ($this->items[$ma]['gia'] !== $gia) {
                $this->canh_bao[] = "Giá $ma lệch: bảng giá " . self::vnd($this->items[$ma]['gia']) . ', THÔNG BÁO ' . self::vnd($gia);
            }
        }
        foreach ($this->ngung_sx as $ma => $thay) {
            if (isset($this->items[$ma])) {
                $this->items[$ma]['ngung_sx'] = $thay ?: true;
            }
        }
        return $this;
    }

    /* =====================================================================
       Bảng giá chuẩn: dòng tiêu đề có cột Mã/Model + cột Giá
       ===================================================================== */

    private function doc_bang(ML_Xlsx $x, $sheet, array $rows, $hang, $nguon)
    {
        $cot   = null;      // bản đồ cột của bảng hiện tại
        $dong  = '';        // dòng sản phẩm (series) hiện tại
        $hang_hien_tai = $hang;
        $nhom  = '';        // nhóm lớn (THẺ NHỚ / NGUỒN / CHÂN ĐẾ) trong sheet phụ kiện
        $dong_sp = array(); // số dòng Excel => mã, để ghép ảnh
        $vung = array();    // các bảng: [dòng tiêu đề, cột ảnh]

        foreach ($rows as $r => $cells) {
            $tieu_de = self::nhan_tieu_de($cells);
            if ($tieu_de) {
                $cot    = $tieu_de;
                $vung[] = array('tu' => $r, 'anh' => $cot['anh'] ?? null);
                continue;
            }
            // Dòng chỉ có 1 ô chữ: tiêu đề nhóm / hãng / dòng sản phẩm
            if (count($cells) === 1) {
                $chu = trim(reset($cells));
                if (preg_match('/^THƯƠNG HIỆU\s+(.+)$/iu', $chu, $m)) {
                    $hang_hien_tai = self::ten_hang($m[1]);
                } elseif (!$cot || mb_strlen($chu) <= 60) {
                    if (!$cot) {
                        $nhom = $chu;   // trước bảng đầu tiên: nhóm lớn của sheet
                    } else {
                        $dong = $chu;
                    }
                    if (preg_match('/^(THẺ NHỚ|NGUỒN|CHÂN ĐẾ)/iu', $chu)) {
                        $nhom = $chu;
                        $hang_hien_tai = $hang;
                    }
                }
                continue;
            }
            if (!$cot) {
                continue;
            }
            $ma = self::chuan_ma($cells[$cot['ma']] ?? '');
            if (!self::la_ma($ma)) {
                // Dòng nhóm nằm ở cột khác (vd. "CAMERA D0T Smart Hybrid Light" ở cột Hình ảnh)
                $chu = trim(implode(' ', $cells));
                if ($chu !== '' && mb_strlen($chu) <= 60 && !preg_match('/\d{5,}/', $chu)) {
                    $dong = $chu;
                }
                continue;
            }
            $mo_ta = $cells[$cot['thong_so'] ?? ''] ?? '';
            $sp    = $this->tao_sp($ma, $hang_hien_tai, $mo_ta, array(
                'gia'        => self::gia($cells[$cot['gia']] ?? ''),
                'gia_so_luong' => isset($cot['gia_sl']) ? self::gia($cells[$cot['gia_sl']] ?? '') : null,
                'tinh_trang' => $cells[$cot['tinh_trang'] ?? ''] ?? '',
                'bao_hanh'   => $cells[$cot['bao_hanh'] ?? ''] ?? '',
                'ten_goi'    => $cells[$cot['ten_goi'] ?? ''] ?? '',
                'dong'       => $dong,
                'sheet'      => $sheet,
                'nguon'      => $nguon,
                'danh_muc'   => self::danh_muc($sheet, $mo_ta, $nhom, $ma),
                'dong_excel' => $r,
            ));
            $this->them($sp);
            $dong_sp[$r] = $ma;
        }
        $this->ghep_anh($x, $sheet, $dong_sp, $vung, array_keys($rows));
    }

    /** Dòng tiêu đề bảng → bản đồ cột, hoặc null nếu không phải dòng tiêu đề. */
    private static function nhan_tieu_de(array $cells)
    {
        $cot = array();
        foreach ($cells as $c => $v) {
            $t = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $v)));
            if (mb_strlen($t) > 40) {
                return null;   // ô dài: là dữ liệu, không phải tiêu đề
            }
            if (preg_match('/^(mã sản phẩm|model|mã|mã thiết bị)/u', $t) && strpos($t, 'thay thế') === false) {
                $cot['ma'] = $c;
            } elseif (preg_match('/giá.*(số lượng|sl)/u', $t)) {
                $cot['gia_sl'] = $c;
            } elseif (strpos($t, 'giá') === 0) {
                $cot['gia'] = $c;
            } elseif (strpos($t, 'thông số') !== false || strpos($t, 'tính năng') !== false) {
                $cot['thong_so'] = $c;
            } elseif (strpos($t, 'tình trạng') === 0) {
                $cot['tinh_trang'] = $c;
            } elseif (strpos($t, 'bảo hành') === 0) {
                $cot['bao_hanh'] = $c;
            } elseif (strpos($t, 'tên gọi') === 0) {
                $cot['ten_goi'] = $c;
            } elseif (strpos($t, 'hình ảnh') === 0) {
                $cot['anh'] = $c;
            }
        }
        return (isset($cot['ma']) && isset($cot['gia'])) ? $cot : null;
    }

    /* =====================================================================
       Sheet đặc biệt
       ===================================================================== */

    /** Mã ngừng SX: cột "Mã ngừng sản xuất" + "Mã thay thế". */
    private function doc_ngung_sx(array $rows)
    {
        $c_ma = $c_thay = null;
        foreach ($rows as $cells) {
            foreach ($cells as $c => $v) {
                $t = mb_strtolower($v);
                if (strpos($t, 'mã ngừng') === 0) {
                    $c_ma = $c;
                } elseif (strpos($t, 'mã thay thế') === 0) {
                    $c_thay = $c;
                }
            }
            if ($c_ma && isset($cells[$c_ma]) && self::la_ma(self::chuan_ma($cells[$c_ma]))) {
                $this->ngung_sx[self::chuan_ma($cells[$c_ma])] = $c_thay ? self::chuan_ma($cells[$c_thay] ?? '') : '';
            }
        }
    }

    /** THÔNG BÁO (IMOU): bảng "MODEL | GIÁ LẺ CŨ | GIÁ LẺ MỚI" để đối chiếu. */
    private function doc_thong_bao(array $rows)
    {
        $c_ma = $c_moi = null;
        foreach ($rows as $cells) {
            foreach ($cells as $c => $v) {
                $t = mb_strtolower($v);
                if ($t === 'model') {
                    $c_ma = $c;
                } elseif (strpos($t, 'giá lẻ mới') === 0) {
                    $c_moi = $c;
                }
            }
            if ($c_ma && $c_moi && isset($cells[$c_ma], $cells[$c_moi])) {
                $gia = self::gia($cells[$c_moi]);
                $ma  = self::chuan_ma($cells[$c_ma]);
                if ($gia && self::la_ma($ma)) {
                    $this->gia_thong_bao[$ma] = $gia;
                }
            }
        }
    }

    /** Giải pháp: "Hệ thống | Mã thiết bị | Hình ảnh | Tính năng chính" → danh sách cho trang giải pháp. */
    private function doc_giai_phap($sheet, array $rows, $hang)
    {
        $c_ma = $c_ht = $c_tn = null;
        $he_thong = '';
        $ds = array();
        foreach ($rows as $cells) {
            foreach ($cells as $c => $v) {
                $t = mb_strtolower($v);
                if (preg_match('/^mã (thiết bị|sản phẩm)$/u', $t)) {   // sheet Văn phòng / Nhà máy ghi khác nhau
                    $c_ma = $c;
                } elseif ($t === 'hệ thống') {
                    $c_ht = $c;
                } elseif (preg_match('/^(tính|chức) năng/u', $t)) {
                    $c_tn = $c;
                }
            }
            if (!$c_ma || !isset($cells[$c_ma]) || !self::la_ma(self::chuan_ma($cells[$c_ma]))) {
                continue;
            }
            if ($c_ht && !empty($cells[$c_ht])) {
                $he_thong = $cells[$c_ht];
            }
            $ds[] = array('he_thong' => $he_thong, 'ma' => self::chuan_ma($cells[$c_ma]), 'tinh_nang' => $cells[$c_tn] ?? '', 'hang' => $hang);
        }
        if ($ds) {
            $this->giai_phap[$sheet] = $ds;
        }
    }

    /**
     * Cáp mạng: mỗi sản phẩm trải nhiều dòng —
     * dòng đầu: tên (A) | mã (B) | "Giá / 1 cuộn" (C); các dòng sau: thông số (A), giá (C).
     */
    private function doc_cap_mang(ML_Xlsx $x, $sheet, array $rows, $hang, $nguon)
    {
        $khoi = array();
        $cur  = null;
        foreach ($rows as $r => $cells) {
            $ma = self::chuan_ma($cells['B'] ?? '');
            if (self::la_ma($ma)) {
                if ($cur) {
                    $khoi[] = $cur;
                }
                $cur = array('ma' => $ma, 'r' => $r, 'ten' => $cells['A'] ?? '', 'dong' => array(), 'gia' => '');
                continue;
            }
            if (!$cur) {
                continue;
            }
            if (!empty($cells['A'])) {
                $cur['dong'][] = $cells['A'];
            }
            if ($cur['gia'] === '' && isset($cells['C']) && stripos($cells['C'], 'giá') !== 0) {
                $cur['gia'] = $cells['C'];
            }
        }
        if ($cur) {
            $khoi[] = $cur;
        }
        $dong_sp = array();
        foreach ($khoi as $k) {
            $mo_ta = $k['ten'] . "\n" . implode("\n", $k['dong']);
            $this->them($this->tao_sp($k['ma'], $hang, $mo_ta, array(
                'gia' => self::gia($k['gia']), 'gia_so_luong' => null, 'tinh_trang' => '', 'bao_hanh' => '', 'ten_goi' => '',
                'dong' => '', 'sheet' => $sheet, 'nguon' => $nguon, 'danh_muc' => self::danh_muc($sheet, $mo_ta, '', $k['ma']), 'dong_excel' => $k['r'],
            )));
            $dong_sp[$k['r']] = $k['ma'];
        }
        $this->ghep_anh($x, $sheet, $dong_sp, array(array('tu' => 0, 'anh' => null)));
    }

    /* =====================================================================
       Sản phẩm
       ===================================================================== */

    private function tao_sp($ma, $hang, $mo_ta, array $f)
    {
        $dong_mo_ta = self::tach_dong($mo_ta);
        $dau        = $dong_mo_ta ? array_shift($dong_mo_ta) : '';
        return array_merge(array(
            'ma'       => $ma,
            'hang'     => $hang,
            // Không có mô tả (vd. thẻ nhớ) → tên theo danh mục: "Thẻ nhớ SanDisk SANDISK-64GB"
            'ten'      => self::dat_ten($dau, $hang, $ma, self::la_danh_muc($f['danh_muc'])),
            'dong_dau' => $dau,
            'thong_so' => $dong_mo_ta,
            'anh'      => null,
            'ngung_sx' => false,
        ), $f, array('tinh_trang' => self::tinh_trang($f['tinh_trang']), 'nhan' => self::nhan($f['tinh_trang'])));
    }

    /** Thêm sản phẩm; mã trùng (vd. phụ kiện lặp ở nhiều sheet) thì gộp, giá lệch thì cảnh báo. */
    private function them(array $sp)
    {
        $ma = $sp['ma'];
        if (!isset($this->items[$ma])) {
            $this->items[$ma] = $sp;
            return;
        }
        $cu = &$this->items[$ma];
        if ($cu['gia'] === null && $sp['gia'] !== null) {
            $cu['gia'] = $sp['gia'];
        } elseif ($sp['gia'] !== null && $cu['gia'] !== $sp['gia']) {
            $this->canh_bao[] = "Mã $ma có 2 giá: " . self::vnd($cu['gia']) . " ({$cu['sheet']}) và " . self::vnd($sp['gia']) . " ({$sp['sheet']}) — giữ giá đầu";
        }
        $cu['cung_o'][] = $sp['sheet'];
    }

    /**
     * Ghép ảnh nổi với dòng sản phẩm: ảnh thuộc sản phẩm có dòng gần nhất phía trên (hoặc chính dòng đó),
     * và không vượt quá dòng sản phẩm kế tiếp. Ảnh nằm trên dòng tiêu đề (logo, banner) bỏ qua.
     * Nhiều ảnh cho 1 sản phẩm → lấy ảnh lớn nhất.
     * $dong_co_chu: các dòng có chữ của sheet. Ảnh không được vượt qua dòng có chữ khác
     * (vd. ảnh nằm ở dòng ghi chú cuối bảng không phải của sản phẩm dòng trên). null = không xét (sản phẩm trải nhiều dòng).
     */
    private function ghep_anh(ML_Xlsx $x, $sheet, array $dong_sp, array $vung, $dong_co_chu = null)
    {
        if (!$dong_sp) {
            return;
        }
        $dau_bang = min(array_column($vung, 'tu'));
        $cac_dong = array_keys($dong_sp);
        sort($cac_dong);
        foreach ($x->images($sheet) as $img) {
            if ($img['row'] <= $dau_bang) {
                continue;
            }
            $chon = null;
            foreach ($cac_dong as $d) {
                if ($d <= $img['row']) {   // ảnh bắt đầu đúng dòng sản phẩm (đã đối chiếu file thật)
                    $chon = $d;
                } else {
                    break;
                }
            }
            if ($chon === null) {
                continue;
            }
            if ($dong_co_chu !== null) {
                foreach ($dong_co_chu as $r) {
                    if ($r > $chon && $r <= $img['row']) {
                        continue 2;   // có dòng chữ khác chen giữa → ảnh không thuộc sản phẩm này
                    }
                }
            }
            $ma  = $dong_sp[$chon];
            $len = strlen((string) $x->file_bytes($img['path']));
            if (!isset($this->items[$ma]['anh']) || $len > $this->items[$ma]['anh']['bytes']) {
                $this->items[$ma]['anh'] = array('path' => $img['path'], 'bytes' => $len, 'file' => $x, 'xlsx' => $x->duong_dan);
            }
        }
    }

    /* =====================================================================
       Quy tắc chuẩn hoá
       ===================================================================== */

    /**
     * Tên theo quy ước của Minh Long:
     * dòng đầu mô tả (bỏ độ phân giải, phần sau dấu phẩy / gạch / trong ngoặc) + Hãng + Mã + độ phân giải.
     */
    /** Dòng đầu mô tả bắt đầu bằng tên một loại thiết bị (không phải thông số như "Cảm biến CMOS…", "4 kênh; …"). */
    const LOAI_THIET_BI = '/^(camera|đầu ghi|switch|bộ |bàn điều khiển|cáp|loa|âm ly|chân đế|giá đỡ|module|wifi|router|adaptor|adapter|nguồn|thẻ nhớ|ổ cứng|màn hình|micro|tủ |hộp |phần mềm|thiết bị|máy )/iu';

    public static function dat_ten($dau, $hang, $ma, $du_phong)
    {
        // Dòng đầu là thông số (không phải tên loại thiết bị) → tên theo danh mục + thông số chính
        if ($dau !== '' && !preg_match(self::LOAI_THIET_BI, ltrim($dau))) {
            $phu = '';
            if (preg_match('/(\d+)\s*kênh/iu', $dau, $m)) {
                $phu .= ' ' . $m[1] . ' kênh';
            }
            if (preg_match('/\b(\d+(?:[.,]\d+)?)\s?MP\b/iu', $dau, $m)) {
                $phu .= ' ' . rtrim(rtrim(str_replace(',', '.', $m[1]), '0'), '.') . 'MP';
            } elseif (preg_match('/\b([2-8])K\b/u', $dau, $m)) {
                $phu .= ' ' . $m[1] . 'K';
            }
            return trim(preg_replace('/\s+/u', ' ', "$du_phong $hang $ma$phu"));
        }
        $s = preg_replace('/\([^)]*\)?/u', '', $dau);           // bỏ phần trong ngoặc (kể cả ngoặc không đóng)
        $s = preg_split('/\s?[-–]\s|[,;:]/u', $s)[0];           // cắt ở dấu phẩy / gạch ngang ("ACUSENSE- hỗ trợ…")
        $s = str_ireplace(array($ma, $hang), '', $s);           // dòng đầu đã chứa sẵn mã / hãng → khỏi lặp
        $s = trim(preg_replace('/\s+/u', ' ', $s), " .-–/\t");
        $s = self::bo_viet_hoa($s);
        if (mb_strlen($s) > 70) {                               // quá dài: cắt ở ranh giới từ
            $s = rtrim(mb_substr($s, 0, mb_strrpos(mb_substr($s, 0, 70), ' ')), ' ,.-');
        }
        $mp = '';
        if (preg_match('/(\d+(?:[.,]\d+)?)\s?MP\b/iu', $s, $m)) {
            $mp = ' ' . rtrim(rtrim(str_replace(',', '.', $m[1]), '0'), '.') . 'MP';
            $s  = trim(preg_replace('/\s*\d+(?:[.,]\d+)?\s?MP\b/iu', '', $s, 1));
        }
        if ($s === '') {
            $s = $du_phong;   // không có mô tả: dùng tên dòng / sheet
        }
        $s = mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
        return trim(preg_replace('/\s+/u', ' ', "$s $hang $ma$mp"));
    }

    /**
     * "ĐẦU GHI HÌNH IP - NVR" → "Đầu ghi hình IP - NVR": chữ viết HOA cả câu thì về chữ thường,
     * giữ nguyên các từ viết tắt kỹ thuật.
     */
    public static function bo_viet_hoa($s)
    {
        $chu = preg_replace('/[^\p{L}]/u', '', $s);
        if ($chu === '' || mb_strlen(preg_replace('/[^\p{Lu}]/u', '', $chu)) / mb_strlen($chu) < 0.6) {
            return $s;   // không phải câu viết hoa
        }
        $viet_tat = array('IP', 'NVR', 'DVR', 'HD', 'FHD', 'TVI', 'HDTVI', 'HD-TVI', 'AHD', 'CVI', 'HD-CVI', 'WIFI', '4G', 'PTZ-IP', 'PTZ', 'POE', 'AI', 'SD', 'USB', 'HDD', 'LTE', 'IR', 'UTP', 'CAT5', 'CAT5E', 'CAT6', 'IMOU', 'GB', 'TB', 'MP', 'NAS', 'RJ45', 'DC', 'AC', 'LED');
        $out = array();
        foreach (preg_split('/(\s+)/u', mb_strtolower($s), -1, PREG_SPLIT_DELIM_CAPTURE) as $w) {
            $out[] = in_array(mb_strtoupper($w), $viet_tat, true) || preg_match('/\d/', $w) ? mb_strtoupper($w) : $w;
        }
        return implode('', $out);
    }

    /** "Phụ kiện > Thẻ nhớ" → "Thẻ nhớ" */
    public static function la_danh_muc($dm)
    {
        $p = explode('>', $dm);
        return trim(end($p));
    }

    /** Ô thông số → các dòng (tách theo xuống dòng và dấu •). */
    public static function tach_dong($text)
    {
        $out = array();
        foreach (preg_split('/\n|[•■●▪◆]/u', (string) $text) as $l) {
            $l = preg_replace('/^[\s\-*■●▪◆•]+|[\s\-*■●▪◆•]+$/u', '', $l);   // trim() cắt theo byte, làm hỏng chữ Việt
            if ($l !== '') {
                $out[] = $l;
            }
        }
        return $out;
    }

    /** "1.069.000", "1069000", "380000.0" → số; "Liên hệ" / trống → null. */
    public static function gia($v)
    {
        $v = trim((string) $v);
        if ($v === '' || preg_match('/liên\s*hệ/iu', $v)) {
            return null;
        }
        if (preg_match('/^\d+(\.0+)?$/', $v)) {
            return (int) $v;
        }
        $so = preg_replace('/[^\d]/', '', $v);
        return strlen($so) >= 4 ? (int) $so : null;
    }

    /**
     * Nhãn hiện trên web theo cột tình trạng (đọc lại mỗi lần nhập, đổi thì nhãn đổi theo):
     * "BÁN HẾT, BỎ MẪU" → 'ngung' (Ngừng kinh doanh) · "COMING SOON" → 'sap-ve' (Sắp về) · còn lại: không nhãn
     * ("Có sẵn", "Liên hệ", "Đặt hàng", "Tháng 1 có hàng"… hiện bình thường).
     */
    public static function nhan($v)
    {
        $t = mb_strtoupper(trim((string) $v));
        if (preg_match('/BỎ MẪU|NGỪNG KINH DOANH|NGỪNG BÁN|DISCONTINUED|EOL/u', $t)) {
            return 'ngung';
        }
        if (preg_match('/COMING SOON|SẮP VỀ|SẮP CÓ/u', $t)) {
            return 'sap-ve';
        }
        return '';
    }

    /** Web chỉ trưng bày giá, không có "hết hàng": mọi dòng trong bảng giá đều là đang bán. */
    public static function tinh_trang($v)
    {
        return 'instock';
    }

    public static function chuan_ma($v)
    {
        return strtoupper(trim(preg_replace('/\s+/u', '', (string) $v)));
    }

    /** Trông giống mã sản phẩm: có chữ + số, không có khoảng trắng, dài 4–40. */
    public static function la_ma($ma)
    {
        return (bool) preg_match('/^(?=.*\d)(?=.*[A-Z])[A-Z0-9][A-Z0-9\-\/()._+]{3,39}$/', $ma);
    }

    public static function ten_hang($v)
    {
        $v = trim($v);
        $map = array('SANDISK' => 'SanDisk', 'DAHUA' => 'Dahua', 'IMOU' => 'IMOU', 'HIKVISION' => 'Hikvision', 'KABEVISION' => 'Kabevision', 'EZVIZ' => 'Ezviz');
        $up = mb_strtoupper($v);
        return $map[$up] ?? mb_convert_case(mb_strtolower($v), MB_CASE_TITLE);
    }

    public static function danh_muc($sheet, $mo_ta, $nhom, $ma = '')
    {
        // Bàn điều khiển Hikvision (DS-1xxxKI) nằm lẫn trong sheet camera, có mã mô tả không ghi "Bàn điều khiển"
        if (preg_match('/^DS-1\d{3}KI/i', (string) $ma)) {
            return 'Phụ kiện > Bàn điều khiển';
        }
        $dau = self::tach_dong($mo_ta)[0] ?? '';
        foreach (self::DANH_MUC_MO_TA as $re => $dm) {
            if (preg_match($re, $dau)) {
                return $dm;
            }
        }
        if ($nhom !== '') {
            foreach (array('THẺ NHỚ' => 'Phụ kiện > Thẻ nhớ', 'NGUỒN' => 'Phụ kiện > Nguồn', 'CHÂN ĐẾ' => 'Phụ kiện > Chân đế') as $k => $dm) {
                if (mb_stripos($nhom, $k) === 0) {
                    return $dm;
                }
            }
        }
        $dm = self::DANH_MUC_SHEET[self::khoa($sheet)] ?? 'Khác';
        // Đầu ghi nằm lẫn trong sheet camera (vd. bộ kit NVS wifi trong sheet "Wifi Camera") → Đầu ghi hình
        if (preg_match('/^đầu ghi/iu', $dau) && strpos($dm, 'Đầu ghi hình') !== 0) {
            return preg_match('/DVR|TVI|AHD|analog/iu', $dau) ? 'Đầu ghi hình > Đầu ghi DVR' : 'Đầu ghi hình > Đầu ghi NVR';
        }
        return $dm;
    }

    public static function khoa($sheet)
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $sheet)));
    }

    public static function vnd($gia)
    {
        return $gia === null ? 'Liên hệ' : number_format($gia, 0, ',', '.') . 'đ';
    }
}
