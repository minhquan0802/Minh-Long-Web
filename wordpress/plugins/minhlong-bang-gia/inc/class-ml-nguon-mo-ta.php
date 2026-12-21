<?php
/**
 * Gom "nguồn" để viết mô tả sản phẩm: thông số Excel + link trang chính hãng + tính năng nổi bật trên trang hãng.
 *
 * - Hikvision: trang theo mã (sitemap hikvision.com), tính năng = danh sách dưới tên sản phẩm (tiếng Anh).
 * - IMOU: trang theo dòng sản phẩm (sitemap imou.com/vn, ghép từ cột "Tên gọi"), nội dung tiếng Việt.
 * Trang đã tải được lưu lại (thư mục trang/) nên chạy lại không tải lại; chờ 1 giây giữa các lần tải.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Nguon_Mo_Ta
{
    const IMOU_SITEMAP = 'https://www.imou.com/sitemap.xml';

    private $thu_muc;
    private $log;
    /** @var ML_Anh_Hikvision */
    private $hik;
    private $imou = array();   // slug => URL trang /vn/product/detail/<slug>

    public function __construct($thu_muc, $thu_muc_anh, $log = null)
    {
        $this->thu_muc = rtrim($thu_muc, '/');
        $this->log     = $log ?: function ($s) {};
        wp_mkdir_p($this->thu_muc . '/trang');
        $this->hik = new ML_Anh_Hikvision($thu_muc_anh, $this->log);
    }

    /** @return array mã => nguồn mô tả */
    public function gom(ML_Bang_Gia $bg)
    {
        $this->hik->doc_sitemap();
        $this->doc_sitemap_imou();
        $ds = array();
        foreach ($bg->items as $ma => $sp) {
            $ds[$ma] = $this->nguon($sp['ma'], $sp['hang'], $sp['ten'], $sp['danh_muc'], $sp['dong_dau'], $sp['thong_so'], $sp['ten_goi'], $sp['gia'], $sp['dong']);
        }
        foreach ($bg->giai_phap as $trang => $tbs) {
            foreach ($tbs as $tb) {
                if (!isset($ds[$tb['ma']])) {
                    $p = wc_get_product(wc_get_product_id_by_sku($tb['ma']));
                    $ds[$tb['ma']] = $this->nguon($tb['ma'], $tb['hang'], $p ? $p->get_name() : $tb['ma'], $tb['he_thong'], '', ML_Bang_Gia::tach_dong($tb['tinh_nang']), '', null, $trang);
                }
            }
        }
        return $ds;
    }

    private function nguon($ma, $hang, $ten, $danh_muc, $dong_dau, $thong_so, $ten_goi, $gia, $dong)
    {
        $url = '';
        $tn  = array();
        if ($hang === 'Hikvision') {
            $url = (string) $this->hik->tim_trang($ma);
            $tn  = $url ? $this->tinh_nang_hikvision($url) : array();
        } elseif ($hang === 'IMOU') {
            $url = (string) $this->tim_trang_imou($ten_goi, $ten);
            $tn  = $url ? $this->tinh_nang_imou($url) : array();
        }
        return array(
            'ma' => $ma, 'ten' => $ten, 'hang' => $hang, 'danh_muc' => $danh_muc, 'gia' => $gia, 'dong_san_pham' => $dong,
            'dong_dau' => $dong_dau, 'thong_so_excel' => array_values($thong_so),
            'link_hang' => $url, 'tinh_nang_hang' => $tn,
        );
    }

    /* ---------- Hikvision ---------- */

    /** Tên + các dòng tính năng (li.product_description_item) dưới tên sản phẩm. */
    private function tinh_nang_hikvision($url)
    {
        $html = $this->trang($url);
        $out  = array();
        if (preg_match('#<h1 class="prod_name[^"]*">(.*?)</h1>#s', $html, $m)) {
            $out[] = self::chu($m[1]);
        }
        if (preg_match_all('#<li class="product_description_item">(.*?)</li>#s', $html, $m)) {
            foreach ($m[1] as $li) {
                $out[] = self::chu($li);
            }
        }
        return array_values(array_unique(array_filter($out)));
    }

    /* ---------- IMOU ---------- */

    private function doc_sitemap_imou()
    {
        $cache = $this->thu_muc . '/trang/.imou-sitemap.xml';
        if (!is_file($cache) || filemtime($cache) < time() - 7 * DAY_IN_SECONDS) {
            $xml = $this->hik->get(self::IMOU_SITEMAP);
            if ($xml) {
                file_put_contents($cache, $xml);
            }
        }
        preg_match_all('#<loc>(https://www\.imou\.com/vn/product/detail/([^<]+))</loc>#', (string) @file_get_contents($cache), $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $this->imou[strtolower($x[2])] = $x[1];
        }
        ($this->log)('Sitemap IMOU (vn): ' . count($this->imou) . ' trang sản phẩm');
    }

    /**
     * "Ranger 2 PRO" → ranger2-pro; "Ranger Dual" → ranger-dual; thêm "-3mp"/"-5mp" theo tên nếu trang chung không có;
     * cuối cùng thử "<dòng>-series".
     */
    private function tim_trang_imou($ten_goi, $ten)
    {
        $ten_goi = strtolower(trim(preg_replace('/\s+/', ' ', (string) $ten_goi)));
        if ($ten_goi === '') {
            return null;
        }
        $a    = sanitize_title($ten_goi);                                  // ranger-2-pro
        $b    = sanitize_title(preg_replace('/([a-z]) (\d)/', '$1$2', $ten_goi));   // ranger2-pro
        $mp   = preg_match('/(\d+)MP\b/i', $ten, $m) ? '-' . $m[1] . 'mp' : '';
        $thu  = array_unique(array($b, $a, $b . $mp, $a . $mp, $b . '-series', $a . '-series', preg_replace('/-pro$/', '', $b) . '-series'));
        foreach ($thu as $s) {
            if (isset($this->imou[$s])) {
                return $this->imou[$s];
            }
        }
        return null;
    }

    /** Nội dung chữ của trang IMOU (tiếng Việt): các dòng đủ dài, bỏ menu / chân trang, tối đa 40 dòng. */
    private function tinh_nang_imou($url)
    {
        $html = $this->trang($url);
        $html = preg_replace('#<(script|style|header|footer|nav)[\s\S]*?</\1>#i', '', $html);
        $out  = array();
        foreach (preg_split('/\n+/', preg_replace('#<[^>]+>#', "\n", $html)) as $l) {
            $l = self::chu($l);
            if (mb_strlen($l) < 12 || mb_strlen($l) > 400 || preg_match('/cookie|©|copyright|đăng ký nhận|subscribe|mua ngay|tìm hiểu thêm|privacy|chính sách/iu', $l)) {
                continue;
            }
            $out[] = $l;
        }
        return array_slice(array_values(array_unique($out)), 0, 40);
    }

    /* ---------- chung ---------- */

    /** HTML trang (lưu tạm vào thư mục trang/, có rồi thì không tải lại). */
    private function trang($url)
    {
        $f = $this->thu_muc . '/trang/' . md5($url) . '.html';
        if (is_file($f)) {
            return file_get_contents($f);
        }
        $html = (string) $this->hik->get($url);
        if ($html !== '') {
            file_put_contents($f, $html);
        }
        return $html;
    }

    private static function chu($html)
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
