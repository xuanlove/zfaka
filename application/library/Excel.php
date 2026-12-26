<?php
/*
 * 功能：生成Excel文件类
 * author:Yinson
 * modify:20160906
 */
/*
 * 调用
 * $excel_obj = new Excel();
 * //设置样式
 * $excel_obj->setStyle(array('id'=>'s_title','Font'=>array('FontName'=>'宋体','Size'=>'12','Bold'=>'1')));
 * //转码
 * $excel_data = $excel_obj->charset($excel_data);
 * 添加多行数据
 * $excel_obj->addArray($excel_data, "UTF8");
 * //添加工作表
 * $excel_obj->addWorksheet($excel_obj->charset('中文', "UTF8"));
 * //生成excel文件
 * $excel_obj->generateXML($excel_obj->charset('中文', "UTF8").'11'.'-'.date('Y-m-d-H',time()));
 */
class Excel{
    /**
     * excel文档头(返回的行)
     *
     * 依照excel xml规范。
     * @access private
     * @var string
     */
    private $header = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                       . "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\"\n"
                       . "xmlns:x=\"urn:schemas-microsoft-com:office:excel\"\n"
                       . "xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\"\n"
                       . "xmlns:html=\"http://www.w3.org/TR/REC-html40\">";

    /**
     * excel页脚
     * 依照excel xml规范。
     *
     * @access private
     * @var string
     */
    private $footer = "</Workbook>";

    /**
     * 文档行(行数组中)
     *
     * @access private
     * @var array
     */
    private $lines = array ();
    /**
     * 工作表(数组)
     *
     * @access private
     * @var array
     */
    private $worksheets = array ();
    /**
     * 单元格样式
     * @access private
     * @var string
     */
    private $cellstyle = array();

    /**
     * 默认单元格数据格式
     * @access private
     * @var string
     */
    private $default_cellformat = "String";

    public function __construct(){
        //设置默认样式
        $this->cellstyle['Default'] = "<Style ss:ID=\"Default\" ss:Name=\"Normal\">\n"
                                       . "<Alignment ss:Vertical=\"Center\"/>\n"
                                       . "<Borders/>\n"
                                       . "<Font ss:FontName=\"宋体\" x:CharSet=\"134\" ss:Size=\"11\" ss:Color=\"#000000\"/>\n"
                                       . "<Interior/>\n"
                                       . "<NumberFormat/>\n"
                                       . "<Protection/>"
                                       . "</Style>";
    }
    /**
     * 添加单行数据
     *
     * @access private
     * @param array 1维数组
     * @todo 行创建
     */
    private function addRow($array)
    {
        if (!is_array($array)) {
            $array = array($array);
        }
        $cells = "";
        foreach($array as $v)
        {
            $cell = is_array($v) ? $v : array('data' => $v);
            $raw = array_key_exists('data', $cell) ? $cell['data'] : '';
            $format = isset($cell['format']) ? $this->normalizeFormat($cell['format']) : $this->default_cellformat;

            $text = $this->cleanXmlText($raw);
            if ($format === 'Number' && !is_numeric($text)) {
                $format = 'String';
            }
            if ($format === 'String' || !is_numeric($text)) {
                if ($text !== '' && ($text[0] === '=' || $text[0] === '+' || $text[0] === '-' || $text[0] === '@') && !is_numeric($text)) {
                    $text = "'" . $text;
                    $format = 'String';
                }
            }

            $style_str = '';
            if (!empty($cell['styleid']) && is_scalar($cell['styleid'])) {
                $style_str = ' ss:StyleID="' . $this->xmlAttr($cell['styleid']) . '"';
            }
            $cells .= '<Cell' . $style_str . '><Data ss:Type="' . $this->xmlAttr($format) . '">'
                . htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8')
                . '</Data></Cell>' . "\n";
        }
        $this->lines[] = "<Row>\n{$cells}</Row>\n";
    }
    /**
     * 添加多行数据
     * @access public
     * @param array 2维数组
     * @todo 构造多行
     */
    public function addArray($array)
    {
        $this->lines = array();
        foreach((array)$array as $k => $v)
        {
            $this->addRow($v);
        }
    }
    /**
     * 添加工作表
     * @access public
     * @param string $sheettitle 工作表名
     * @todo 构造工作表XML
     */
    public function addWorksheet($sheettitle)
    {
        $sheettitle = $this->cleanXmlText($sheettitle);
        $cleaned = preg_replace('/[\\\\\/\?\*:\[\]]/', '', $sheettitle);
        if (is_string($cleaned)) {
            $sheettitle = $cleaned;
        }
        if (function_exists('mb_substr')) {
            $sheettitle = mb_substr($sheettitle, 0, 31, 'UTF-8');
        } else {
            $sheettitle = substr($sheettitle, 0, 31);
        }
        if ($sheettitle === '') {
            $sheettitle = 'Sheet' . (count($this->worksheets) + 1);
        }
        $this->worksheets[] = "\n<Worksheet ss:Name=\"" . $this->xmlAttr($sheettitle) . "\">\n<Table ss:DefaultRowHeight=\"20\">\n"
            . "<Column ss:Index=\"1\" ss:AutoFitWidth=\"0\"/>\n"
            . implode ("\n", $this->lines)
            . "</Table>\n</Worksheet>\n";
    }
    /**
     * 设置单元格样式
     *
     * @access public
     * @param array 样式数组例如： array('id'=>'s_title','Font'=>array('FontName'=>'宋体','Size'=>'12','Bold'=>'1'));
     * 当id为Default时，为表格的默认样式
     */
    public function setStyle($style_arr)
    {
        if(empty($style_arr) || !is_array($style_arr) || empty($style_arr['id']))
        {
            return false;
        }
        $id = (string)$style_arr['id'];
        unset($style_arr['id']);
        $style_str = "<Style ss:ID=\"" . $this->xmlAttr($id) . "\">";
        foreach($style_arr as $k=>$v){
            if (!is_string($k) || !preg_match('/^[a-zA-Z0-9]+$/', $k)) {
                continue;
            }
            $tmp = '';
            foreach((array)$v as $k_item=>$v_item)
            {
                if (!is_string($k_item) || !preg_match('/^[a-zA-Z0-9]+$/', $k_item) || !is_scalar($v_item)) {
                    continue;
                }
                $tmp .= ' ss:' . $k_item . '="' . $this->xmlAttr($v_item) . '"';
            }
            $style_str .= "<{$k} {$tmp}/>";
        }

        $this->cellstyle[$id] = $style_str."</Style>";
    }
    /**
     * 设置默认单元格格式
     *
     * @access public
     * @param string
     */
    public function setDefaultFormat($format_str)
    {
        if(!is_string($format_str) || trim($format_str) === '')
        {
            return false;
        }
        $normalized = $this->normalizeFormat($format_str, true);
        if ($normalized === '') {
            return false;
        }
        $this->default_cellformat = $normalized;
        return true;
    }
    /**
     * 生成excel文件
     * 最后生成excel文件,并使用header()函数来将它交付给浏览器。
     * @access public
     * @param string $filename 文件名称
     */
    public function generateXML ($filename)
    {
        $filename = str_replace(array("\r", "\n", '"'), '', (string)$filename);
        $encoded_filename = str_replace("+", "%20", urlencode($filename));
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
        if (!headers_sent()) {
            header("Content-Type: application/vnd.ms-excel");
            if(preg_match("/MSIE/", $ua))
            {
                header("Content-Disposition: attachment; filename=\"{$encoded_filename}.xls\"");
            }
            elseif(preg_match("/Firefox/", $ua))
            {
                header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($filename) . ".xls");
            }
            else
            {
                header("Content-Disposition: attachment; filename=\"{$encoded_filename}.xls\"");
            }
            header("Cache-Control: max-age=0");
        }
        echo $this->header;
        echo "\n<Styles>";
        foreach((array)$this->cellstyle as $k=>$v)
        {
            echo "\n".$v;
        }
        echo "\n</Styles>";
        echo implode ("\n", $this->worksheets);
        echo $this->footer;
    }
    /**
     * 转码函数
     *
     * @param mixed $content
     * @param string $from
     * @param string $to
     * @return mixed
     */
    public function charset($content, $from='gbk', $to='utf-8')
    {
        $from = (string)$from;
        $to = (string)$to;
        $from = strtoupper($from) == 'UTF8' ? 'utf-8' : $from;
        $to = strtoupper($to) == 'UTF8' ? 'utf-8' : $to;
        if (strtoupper($from) === strtoupper($to) || empty($content))
        {
            return $content;
        }
        return $this->convertRecursive($content, $from, $to);
    }

    private function convertRecursive($content, $from, $to)
    {
        if (is_array($content)) {
            $out = array();
            foreach ($content as $k => $v) {
                $newKey = is_string($k) ? $this->convertString($k, $from, $to) : $k;
                $out[$newKey] = $this->convertRecursive($v, $from, $to);
            }
            return $out;
        }
        if (is_string($content)) {
            return $this->convertString($content, $from, $to);
        }
        return $content;
    }

    private function convertString($str, $from, $to)
    {
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($str, $to, $from);
        }
        if (function_exists('iconv')) {
            $converted = @iconv($from, $to, $str);
            if ($converted !== false) {
                return $converted;
            }
        }
        return $str;
    }

    private function normalizeFormat($format, $strict = false)
    {
        $f = is_string($format) ? strtolower(trim($format)) : '';
        $map = array('string' => 'String', 'number' => 'Number', 'datetime' => 'DateTime', 'boolean' => 'Boolean');
        if (isset($map[$f])) {
            return $map[$f];
        }
        return $strict ? '' : 'String';
    }

    private function xmlAttr($value)
    {
        $str = $this->cleanXmlText($value);
        return htmlspecialchars($str, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function cleanXmlText($value)
    {
        if (is_string($value)) {
            $str = $value;
        } elseif (is_scalar($value) || $value === null) {
            $str = (string)$value;
        } else {
            $str = '';
        }

        if ($str !== '' && function_exists('mb_check_encoding') && !mb_check_encoding($str, 'UTF-8')) {
            $converted = false;
            if (function_exists('iconv')) {
                $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $str);
            }
            if (is_string($converted)) {
                $str = $converted;
            } elseif (function_exists('mb_convert_encoding')) {
                $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
            }
        }
        if ($str === '') {
            return '';
        }
        $clean = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}}]/u', '', $str);
        return is_string($clean) ? $clean : $str;
    }
}
