<?php
/**
 * Tải ảnh sản phẩm chính hãng từ hikvision.com/vn (khách hàng cho phép dùng ảnh hãng).
 *
 * Cách làm: sitemap của Hikvision liệt kê mọi trang sản phẩm, đường dẫn kết thúc bằng mã model
 * (vd. …/ds-7104ni-q1-4p-m/) → ghép theo mã → mở trang → lấy ảnh góc nghiêng (-P-) bản 1280px.
 * Ảnh lưu vào một thư mục, tên file = mã; lệnh "wp ml-gia nhap --anh-that=<thư mục>" dùng để thay ảnh tạm.
 *
 * Lịch sự với máy chủ hãng: tự xưng danh, chờ 1 giây giữa các lần tải (robots.txt: Crawl-delay 1),
 * sitemap lưu tạm 7 ngày, ảnh đã có thì không tải lại.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Anh_Hikvision
{
    const UA       = 'Mozilla/5.0 (compatible; MinhLongTek-AnhSanPham/1.0; +https://minhlongtek.com)';
    const SITEMAP  = array('https://www.hikvision.com/vn/sitemap.xml', 'https://www.hikvision.com/en/sitemap.xml');
    const CHO_GIAY = 1;

    private $thu_muc;
    private $log;
    private $trang = array();   // slug cuối đường dẫn => URL trang sản phẩm (ưu tiên trang VN)

    public function __construct($thu_muc, $log = null)
    {
        $this->thu_muc = rtrim($thu_muc, '/');
        $this->log     = $log ?: function ($s) {};
        if (!is_dir($this->thu_muc)) {
            wp_mkdir_p($this->thu_muc);
        }
    }

    /**
     * @param string[] $cac_ma  mã Hikvision cần ảnh
     * @return array thống kê
     */
    public function tai(array $cac_ma, $gioi_han = 0)
    {
        $this->doc_sitemap();
        $kq = array('da_co' => 0, 'tai' => 0, 'khong_thay' => 0, 'loi' => 0, 'khong_thay_ma' => array());
        $dem = 0;
        foreach ($cac_ma as $ma) {
            if ($this->file_anh($ma)) {
                $kq['da_co']++;
                continue;
            }
            $url = $this->tim_trang($ma);
            if (!$url) {
                $kq['khong_thay']++;
                $kq['khong_thay_ma'][] = $ma;
                continue;
            }
            if ($gioi_han && $dem >= $gioi_han) {
                break;
            }
            $dem++;
            $anh = $this->anh_tu_trang($url);
            if ($anh && $this->luu($ma, $anh)) {
                $kq['tai']++;
                ($this->log)("✓ $ma");
            } else {
                $kq['loi']++;
                ($this->log)("✗ $ma: không lấy được ảnh ($url)");
            }
        }
        return $kq;
    }

    /** File ảnh đã tải của mã (nếu có). */
    public function file_anh($ma)
    {
        foreach (array('png', 'jpg', 'webp') as $ext) {
            $f = $this->thu_muc . '/' . self::ten_file($ma) . '.' . $ext;
            if (is_file($f) && filesize($f) > 0) {
                return $f;
            }
        }
        return null;
    }

    /** Tên file an toàn từ mã: "DS-7104NI-Q1/4P/M" → "DS-7104NI-Q1_4P_M" (khớp với bộ nhập). */
    public static function ten_file($ma)
    {
        return preg_replace('/[^A-Za-z0-9\-_.()]/', '_', $ma);
    }

    /* ---------- Sitemap & ghép mã ---------- */

    private function doc_sitemap()
    {
        foreach (self::SITEMAP as $i => $url) {
            $cache = $this->thu_muc . '/.sitemap-' . $i . '.xml';
            if (!is_file($cache) || filemtime($cache) < time() - 7 * DAY_IN_SECONDS) {
                $xml = $this->get($url);
                if ($xml) {
                    file_put_contents($cache, $xml);
                }
            }
            $xml = is_file($cache) ? file_get_contents($cache) : '';
            preg_match_all('#<loc>([^<]+/products/[^<]+)</loc>#', $xml, $m);
            foreach ($m[1] as $u) {
                $slug = strtolower(basename(rtrim($u, '/')));
                if (!isset($this->trang[$slug])) {   // sitemap VN đọc trước → được ưu tiên
                    $this->trang[$slug] = $u;
                }
            }
        }
        ($this->log)('Sitemap Hikvision: ' . count($this->trang) . ' trang sản phẩm');
    }

    /**
     * Trang sản phẩm của mã: khớp đúng trước, không có thì biến thể ngắn nhất
     * (vd. DS-2CD2043G2-LI2U → ds-2cd2043g2-li2u-vie: bản cho Việt Nam, cùng ảnh).
     */
    public function tim_trang($ma)
    {
        $bien_the = array();
        foreach (array($ma, preg_replace('/\((EUR|STD|B)\)/i', '', $ma)) as $m) {
            $s          = strtolower(preg_replace('/[^A-Za-z0-9]/', '-', $m));
            $bien_the[] = $s;
            $bien_the[] = rtrim($s, '-');
        }
        $bien_the = array_unique($bien_the);
        foreach ($bien_the as $s) {
            if (isset($this->trang[$s])) {
                return $this->trang[$s];
            }
        }
        foreach ($bien_the as $s) {
            $tot = null;
            foreach ($this->trang as $k => $u) {
                if (strpos($k, $s . '-') === 0 && ($tot === null || strlen($k) < strlen($tot))) {
                    $tot = $k;
                }
            }
            if ($tot !== null) {
                return $this->trang[$tot];
            }
        }
        return null;
    }

    /* ---------- Trang sản phẩm → ảnh ---------- */

    /** Ảnh góc nghiêng (-P-) nếu có, không thì ảnh sản phẩm đầu tiên; lấy bản 1280px. */
    private function anh_tu_trang($url)
    {
        $html = $this->get($url);
        if (!$html) {
            return null;
        }
        preg_match_all('#https://assets\.hikvision\.com/prd/[^"\'\s?]+?\.(?:png|jpe?g)#i', $html, $m);
        $anh = array_values(array_unique(array_filter($m[0], function ($u) {
            return strpos($u, '.thumb.') === false;
        })));
        if (!$anh) {
            return null;
        }
        $chon = $anh[0];
        foreach ($anh as $u) {
            if (stripos($u, '-P-') !== false) {
                $chon = $u;
                break;
            }
        }
        return $this->get($chon . '.thumb.1280.1280.png') ?: $this->get($chon);
    }

    private function luu($ma, $bytes)
    {
        $kt = @getimagesizefromstring($bytes);
        if (!$kt) {
            return false;
        }
        $ext = $kt['mime'] === 'image/png' ? 'png' : 'jpg';
        return (bool) file_put_contents($this->thu_muc . '/' . self::ten_file($ma) . '.' . $ext, $bytes);
    }

    /** GET lịch sự: tự xưng danh, chờ giữa các lần gọi. */
    private function get($url)
    {
        static $lan_cuoi = 0;
        $cho = self::CHO_GIAY - (microtime(true) - $lan_cuoi);
        if ($cho > 0) {
            usleep((int) ($cho * 1e6));
        }
        $lan_cuoi = microtime(true);
        $r = wp_remote_get($url, array('timeout' => 30, 'user-agent' => self::UA));
        if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) {
            return null;
        }
        return wp_remote_retrieve_body($r);
    }
}
