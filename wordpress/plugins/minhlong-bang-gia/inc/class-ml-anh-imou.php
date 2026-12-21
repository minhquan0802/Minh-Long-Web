<?php
/**
 * IMOU: link trang chính hãng + ảnh sản phẩm nền trắng từ imou.com/vn (khách cho phép dùng ảnh hãng).
 *
 * - Trang sản phẩm IMOU theo DÒNG (vd. /vn/product/detail/ranger-dual), không theo mã → ghép từ cột "Tên gọi"
 *   trong Excel (Ranger 2 PRO → ranger2-pro), danh sách trang lấy từ sitemap imou.com.
 * - Ảnh nền trắng: trang /vn/products chứa dữ liệu (khối __NUXT_DATA__) "dòng sản phẩm → ảnh đại diện".
 *   Ảnh trên trang chi tiết là ảnh đời sống (phòng khách…) nên không dùng.
 * - Ảnh lưu vào thư mục ảnh thật, tên file = mã; không tìm thấy thì giữ ảnh trong Excel.
 * Lịch sự với máy chủ hãng như Hikvision: tự xưng danh, chờ 1 giây / lần, lưu tạm 7 ngày.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Anh_Imou
{
    const SITEMAP  = 'https://www.imou.com/sitemap.xml';
    const DANH_SACH = 'https://www.imou.com/vn/products';

    private $thu_muc;
    /** @var ML_Anh_Hikvision dùng lại hàm tải lịch sự (get) */
    private $http;
    private $trang = null;   // slug => URL trang chi tiết (vn)
    private $anh   = null;   // slug => URL ảnh nền trắng

    public function __construct($thu_muc)
    {
        $this->thu_muc = rtrim($thu_muc, '/');
        $this->http    = new ML_Anh_Hikvision($thu_muc);
    }

    /** Link trang chính hãng của sản phẩm IMOU (theo "Tên gọi" trong Excel, vd. "Ranger 2 PRO"). */
    public function tim_trang($ten_goi, $ten = '')
    {
        $slug = $this->tim_slug($ten_goi, $ten);
        return $slug ? $this->trang[$slug] : null;
    }

    /**
     * Tải ảnh cho các sản phẩm IMOU (mảng mã => array(ten_goi, ten)). Ảnh đã có thì bỏ qua.
     * @return array thống kê như ML_Anh_Hikvision::tai
     */
    public function tai(array $sp)
    {
        $this->nap_anh();
        $kq = array('da_co' => 0, 'tai' => 0, 'khong_thay' => 0, 'loi' => 0, 'khong_thay_ma' => array());
        foreach ($sp as $ma => $t) {
            if ($this->http->file_anh($ma)) {
                $kq['da_co']++;
                continue;
            }
            $slug = $this->tim_slug($t[0], $t[1]);
            $url  = $slug ? $this->anh_cua($slug) : null;
            if (!$url) {
                $kq['khong_thay']++;
                $kq['khong_thay_ma'][] = $ma;
                continue;
            }
            $bytes = $this->tai_anh($url);
            $kt    = $bytes ? @getimagesizefromstring($bytes) : false;
            if ($kt && file_put_contents($this->thu_muc . '/' . ML_Anh_Hikvision::ten_file($ma) . '.' . ($kt['mime'] === 'image/png' ? 'png' : 'jpg'), $bytes)) {
                $kq['tai']++;
            } else {
                $kq['loi']++;
            }
        }
        return $kq;
    }

    /* ---------- ghép dòng sản phẩm ---------- */

    /** "Ranger 2 PRO" → ranger2-pro / ranger-2-pro; thêm "-3mp"… theo tên; cuối cùng "<dòng>-series". */
    private function tim_slug($ten_goi, $ten)
    {
        $this->nap_trang();
        $ten_goi = strtolower(trim(preg_replace('/\s+/', ' ', (string) $ten_goi)));
        if ($ten_goi === '') {
            return null;
        }
        $a   = sanitize_title($ten_goi);
        $b   = sanitize_title(preg_replace('/([a-z]) (\d)/', '$1$2', $ten_goi));
        $mp  = preg_match('/(\d+)MP\b/i', $ten, $m) ? '-' . $m[1] . 'mp' : '';
        foreach (array_unique(array($b, $a, $b . $mp, $a . $mp, $b . '-series', $a . '-series', preg_replace('/-pro$/', '', $b) . '-series')) as $s) {
            if (isset($this->trang[$s])) {
                return $s;
            }
        }
        return null;
    }

    /** Ảnh của dòng; không có thì biến thể gần nhất (vd. ranger2-pro → ranger2-pro-3mp). */
    private function anh_cua($slug)
    {
        if (isset($this->anh[$slug])) {
            return $this->anh[$slug];
        }
        $tot = null;
        foreach (array_keys($this->anh) as $k) {
            if (strpos($k, $slug . '-') === 0 && ($tot === null || strlen($k) < strlen($tot))) {
                $tot = $k;
            }
        }
        return $tot ? $this->anh[$tot] : null;
    }

    /* ---------- nạp dữ liệu từ imou.com (lưu tạm 7 ngày) ---------- */

    private function nap_trang()
    {
        if ($this->trang !== null) {
            return;
        }
        $this->trang = array();
        preg_match_all('#<loc>(https://www\.imou\.com/vn/product/detail/([^<]+))</loc>#', $this->tam('imou-sitemap.xml', self::SITEMAP), $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $this->trang[strtolower($x[2])] = $x[1];
        }
    }

    /** Khối __NUXT_DATA__ (mảng nén: giá trị trỏ nhau theo chỉ số) → các đối tượng có url + imageUrl. */
    private function nap_anh()
    {
        if ($this->anh !== null) {
            return;
        }
        $this->anh = array();
        $html = $this->tam('imou-products.html', self::DANH_SACH);
        if (!preg_match('#<script[^>]*id="__NUXT_DATA__"[^>]*>(.*?)</script>#s', $html, $m)) {
            return;
        }
        $arr = json_decode($m[1], true);
        foreach ((array) $arr as $o) {
            if (!is_array($o) || !isset($o['url'], $o['imageUrl']) || !is_int($o['url']) || !is_int($o['imageUrl'])) {
                continue;
            }
            $slug = $arr[$o['url']] ?? null;
            $img  = $arr[$o['imageUrl']] ?? null;
            if (is_string($slug) && is_string($img) && strpos($img, 'https://static-website.imou.com/') === 0 && !isset($this->anh[$slug])) {
                $this->anh[strtolower($slug)] = $img;
            }
        }
    }

    private function tam($ten, $url)
    {
        $f = $this->thu_muc . '/.' . $ten;
        if (!is_file($f) || filemtime($f) < time() - 7 * DAY_IN_SECONDS) {
            $noi_dung = $this->http->get($url);
            if ($noi_dung) {
                file_put_contents($f, $noi_dung);
            }
        }
        return is_file($f) ? (string) file_get_contents($f) : '';
    }

    private function tai_anh($url)
    {
        return $this->http->get($url);
    }
}
