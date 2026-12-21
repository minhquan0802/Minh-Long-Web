<?php
/**
 * Đọc file .xlsx (chỉ những gì cần cho bảng giá) mà không cần thư viện ngoài:
 * chữ trong ô (giữ xuống dòng), và ảnh nổi trên trang tính kèm vị trí ô.
 * Đọc thẳng XML trong file zip nên file 20+ MB (chủ yếu là ảnh) vẫn nhẹ bộ nhớ.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ML_Xlsx
{
    /** @var ZipArchive */
    private $zip;
    private $strings = array();
    private $sheets  = array();   // tên sheet => đường dẫn xml trong zip
    public $duong_dan;             // đường dẫn file .xlsx

    /** @param bool $chi_anh chỉ mở file để lấy ảnh (bỏ qua đọc chữ / danh sách sheet) — dùng khi nhập từng lô */
    public function __construct($file, $chi_anh = false)
    {
        $this->duong_dan = $file;
        $this->zip = new ZipArchive();
        if ($this->zip->open($file) !== true) {
            throw new RuntimeException('Không mở được file Excel: ' . $file);
        }
        if (!$chi_anh) {
            $this->load_strings();
            $this->load_sheets();
        }
    }

    public function __destruct()
    {
        if ($this->zip) {
            $this->zip->close();
        }
    }

    /** Tên các sheet theo thứ tự trong file. */
    public function sheet_names()
    {
        return array_keys($this->sheets);
    }

    /**
     * Các dòng có dữ liệu của một sheet.
     * @return array số dòng (bắt đầu từ 1) => array('A' => 'chữ', 'B' => ...)
     */
    public function rows($sheet)
    {
        $xml  = $this->xml($this->sheets[$sheet]);
        $rows = array();
        if ($xml === null) {
            return $rows;
        }
        foreach ($xml->sheetData->row as $row) {
            $r     = (int) $row['r'];
            $cells = array();
            foreach ($row->c as $c) {
                $col = preg_replace('/\d+/', '', (string) $c['r']);
                $val = $this->cell_value($c);
                if ($val !== '') {
                    $cells[$col] = $val;
                }
            }
            if ($cells) {
                $rows[$r] = $cells;
            }
        }
        // Ô gộp DỌC trong một cột (vd. thông số D15:D18 dùng chung cho 4 mã): Excel chỉ lưu chữ ở ô đầu
        // → điền xuống các dòng còn lại. Ô gộp ngang (tiêu đề trải nhiều cột) giữ nguyên.
        if (isset($xml->mergeCells)) {
            foreach ($xml->mergeCells->mergeCell as $mc) {
                if (!preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', (string) $mc['ref'], $m) || $m[1] !== $m[3] || $m[2] === $m[4]) {
                    continue;
                }
                $col = $m[1];
                $val = $rows[(int) $m[2]][$col] ?? '';
                if ($val === '') {
                    continue;
                }
                for ($r = (int) $m[2] + 1; $r <= (int) $m[4]; $r++) {
                    if (isset($rows[$r]) && !isset($rows[$r][$col])) {
                        $rows[$r][$col] = $val;
                    }
                }
            }
        }
        return $rows;
    }

    /**
     * Ảnh nổi trên sheet.
     * @return array mỗi phần tử: array('row' => dòng (từ 1), 'col' => 'A', 'path' => đường dẫn trong zip)
     */
    public function images($sheet)
    {
        $sheet_path = $this->sheets[$sheet];
        $drawing    = $this->rel_target($sheet_path, 'drawing');
        if (!$drawing) {
            return array();
        }
        $xml = $this->xml($drawing);
        if ($xml === null) {
            return array();
        }
        $images = array();
        $xml->registerXPathNamespace('xdr', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
        $xml->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        foreach ($xml->xpath('//xdr:twoCellAnchor|//xdr:oneCellAnchor') as $anchor) {
            $anchor->registerXPathNamespace('xdr', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
            $anchor->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
            $from = $anchor->xpath('xdr:from');
            $blip = $anchor->xpath('.//a:blip');
            if (!$from || !$blip) {
                continue;
            }
            $embed = (string) $blip[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->embed;
            $path  = $this->rel_target($drawing, null, $embed);
            if (!$path) {
                continue;
            }
            $f        = $from[0]->children('http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
            $images[] = array(
                'row'  => (int) $f->row + 1,
                'col'  => self::col_letter((int) $f->col),
                'path' => $path,
            );
        }
        return $images;
    }

    /** Nội dung nhị phân của một file trong zip (ảnh). */
    public function file_bytes($path)
    {
        return $this->zip->getFromName($path);
    }

    /** 0 → A, 25 → Z, 26 → AA */
    public static function col_letter($i)
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    /* ---------- nội bộ ---------- */

    private function xml($path)
    {
        $data = $this->zip->getFromName($path);
        if ($data === false) {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        $xml  = simplexml_load_string($data);
        libxml_use_internal_errors($prev);
        // Không dùng "$xml ?: null": XML chỉ có phần tử có namespace (vd. xdr: trong drawing) bị PHP coi là "rỗng" = false
        return $xml === false ? null : $xml;
    }

    private function load_strings()
    {
        $xml = $this->xml('xl/sharedStrings.xml');
        if ($xml === null) {
            return;
        }
        foreach ($xml->si as $si) {
            $this->strings[] = self::rich_text($si);
        }
    }

    private function load_sheets()
    {
        $wb   = $this->xml('xl/workbook.xml');
        $rels = $this->rels('xl/workbook.xml');
        foreach ($wb->sheets->sheet as $s) {
            $id = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
            if (isset($rels[$id])) {
                $this->sheets[(string) $s['name']] = $rels[$id]['path'];
            }
        }
    }

    /** Đọc file .rels đi kèm một phần tử, trả về id => array(type, path đầy đủ trong zip). */
    private function rels($part)
    {
        $rels_path = dirname($part) . '/_rels/' . basename($part) . '.rels';
        $xml       = $this->xml($rels_path);
        $out       = array();
        if ($xml === null) {
            return $out;
        }
        foreach ($xml->Relationship as $r) {
            $target = (string) $r['Target'];
            $path   = $target[0] === '/' ? ltrim($target, '/') : self::normalize(dirname($part) . '/' . $target);
            $out[(string) $r['Id']] = array('type' => basename((string) $r['Type']), 'path' => $path);
        }
        return $out;
    }

    /** Đích của quan hệ theo loại (vd. 'drawing') hoặc theo id. */
    private function rel_target($part, $type = null, $id = null)
    {
        foreach ($this->rels($part) as $rid => $rel) {
            if (($id !== null && $rid === $id) || ($type !== null && $rel['type'] === $type)) {
                return $rel['path'];
            }
        }
        return null;
    }

    private static function normalize($path)
    {
        $out = array();
        foreach (explode('/', $path) as $seg) {
            if ($seg === '..') {
                array_pop($out);
            } elseif ($seg !== '.' && $seg !== '') {
                $out[] = $seg;
            }
        }
        return implode('/', $out);
    }

    /** Chữ của <si>/<is>: nối các đoạn chữ định dạng (rich text), giữ xuống dòng. */
    private static function rich_text($node)
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $s = '';
        foreach ($node->r as $run) {
            $s .= (string) $run->t;
        }
        return $s;
    }

    private function cell_value($c)
    {
        $type = (string) $c['t'];
        if ($type === 's') {
            $v = $this->strings[(int) $c->v] ?? '';
        } elseif ($type === 'inlineStr') {
            $v = self::rich_text($c->is);
        } else {
            $v = (string) $c->v;
        }
        $v = trim(str_replace(array("\r\n", "\r"), "\n", $v));
        // Chữ Việt trong Excel có thể là dạng tổ hợp (NFD: chữ + dấu rời) → đưa về dạng dựng sẵn (NFC) để so khớp đúng
        if ($v !== '' && class_exists('Normalizer') && !Normalizer::isNormalized($v)) {
            $v = Normalizer::normalize($v);
        }
        return $v;
    }
}
