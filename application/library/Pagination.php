<?php
/**
 * File: Pagination.php
 * Functionality: 分页类，从CI移植过来的
 * Author: 资料空白
 * Date: 2018-6-8
 */
class Pagination {

	var $base_url			= ''; // The page we are linking to
	var $prefix				= ''; // A custom prefix added to the path.
	var $suffix				= ''; // A custom suffix added to the path.
	var $total_rows			=  0; // Total number of items (database results)
	var $per_page			= 10; // Max number of items you want shown per page
	var $num_links			=  2; // Number of "digit" links to show before/after the currently viewed page
	var $cur_page			=  0; // The current page being viewed
	var $use_page_numbers	= TRUE; // Use page number for segment instead of offset
	var $first_link			= '第一页';
	var $next_link			= '下一页';
	var $prev_link			= '上一页';
	var $last_link			= '最后一页';
	var $full_tag_open		= '<ul class="pagination">';
	var $full_tag_close		= '</ul>';
	var $first_tag_open		= '<li>';
	var $first_tag_close	= '</li>';
	var $last_tag_open		= '<li class="last">';
	var $last_tag_close		= '</li>';
	var $first_url			= ''; // Alternative URL for the First Page.
	var $cur_tag_open		= '<li class="active"><a>';
	var $cur_tag_close		= '</a></li>';
	var $next_tag_open		= '<li class="next">';
	var $next_tag_close		= '</li>';
	var $prev_tag_open		= '<li class="prev">';
	var $disable_tag		= '<li class="disabled">';
	var $prev_tag_close		= '</li>';
	var $num_tag_open		= '<li>';
	var $num_tag_close		= '</li>';
	var $page_query_string	= FALSE;
	var $query_string_segment = 'p';
	var $display_pages		= TRUE;
	var $anchor_class		= '';
	var $Get_Post_Strs= ''; // 这里添加了一个参数，专门是输出到路径的数据
	var $get_post_params=array();//这里添加了一个参数 ，用于接收数组的
    var $display_total_page = FALSE;
    var $first_last_link = FALSE;
    var $total_page_tag_open		= '<li class="active"><a href="javascript:;">共 ';
    var $total_page_tag_close		= ' 页</a></li>';
	/**
	 * Constructor
	 *
	 * @access	public
	 * @param	array	initialization parameters
	 */
	public function __construct($params = array())
	{
		if (is_array($params) && count($params) > 0)
		{
			$this->initialize($params);
		}
	}

	// --------------------------------------------------------------------

	/**
	 * Initialize Preferences
	 *
	 * @access	public
	 * @param	array	initialization parameters
	 * @return	void
	 */
	function initialize($params = array())
	{
		if (is_array($params) && count($params) > 0)
		{
			foreach ($params as $key => $val)
			{
				if (isset($this->$key))
				{
					$this->$key = $val;
				}
			}
		}
	}

	// --------------------------------------------------------------------

	/**
	 * Generate the pagination links
	 *
	 * @access	public
	 * @return	string
	 */
	function create_links()
	{
		$totalRows = (int)$this->total_rows;
		$perPage = (int)$this->per_page;

		if ($totalRows <= 0 || $perPage <= 0)
		{
			return '';
		}

		$numPages = (int)ceil($totalRows / $perPage);
		if ($numPages <= 1)
		{
			return '';
		}

		$usePageNumbers = (bool)$this->use_page_numbers;
		$basePage = $usePageNumbers ? 1 : 0;

		$numLinks = (int)$this->num_links;
		if ($numLinks < 1)
		{
			throw new \InvalidArgumentException('Your number of links must be a positive number.');
		}

		$curInput = is_numeric($this->cur_page) ? (int)$this->cur_page : $basePage;
		if ($usePageNumbers)
		{
			$uriPage = $curInput < 1 ? $basePage : $curInput;
			if ($uriPage > $numPages)
			{
				$uriPage = $numPages;
			}
			$curPage = $uriPage;
		}
		else
		{
			$uriPage = $curInput < 0 ? 0 : $curInput;
			if ($uriPage > $totalRows)
			{
				$uriPage = ($numPages - 1) * $perPage;
			}
			$curPage = (int)floor(($uriPage / $perPage) + 1);
		}

		$extraQuery = '';
		if (is_array($this->get_post_params) && !empty($this->get_post_params))
		{
			$qs = http_build_query($this->get_post_params, '', '&');
			if (is_string($qs) && $qs !== '') {
				$extraQuery .= '&' . $qs;
			}
		}
		if (is_string($this->Get_Post_Strs) && $this->Get_Post_Strs !== '')
		{
			$extraQuery .= '&' . ltrim($this->Get_Post_Strs, '&?');
		}

		$baseRaw = rtrim((string)$this->base_url);
		$qsKey = rawurlencode((string)$this->query_string_segment);
		$sep = (strpos($baseRaw, '?') !== false) ? '&' : '?';
		$baseUrl = rtrim($baseRaw, '&?') . $sep . $qsKey . '=';

		$firstUrlRaw = $this->first_url !== '' ? (string)$this->first_url : $baseUrl;
		$firstHref = $this->appendExtra($firstUrlRaw, $extraQuery);
		$anchorAttr = $this->anchor_class !== '' ? 'class="' . $this->esc($this->anchor_class) . '" ' : '';

		$start = (($curPage - $numLinks) > 0) ? $curPage - ($numLinks - 1) : 1;
		$end = (($curPage + $numLinks) < $numPages) ? $curPage + $numLinks : $numPages;

		$output = '';

		// Render the "First" link
		if ($this->first_link !== FALSE && $curPage > ($numLinks + 1) && $this->first_last_link !== FALSE)
		{
			$href = ($this->first_url !== '') ? $firstHref : $this->appendExtra($baseUrl, $extraQuery);
			$output .= $this->first_tag_open . '<a ' . $anchorAttr . 'href="' . $this->esc($href) . '">' . $this->esc($this->first_link) . '</a>' . $this->first_tag_close;
		}

		// Render the "previous" link
		if ($this->prev_link !== FALSE && $curPage != $basePage)
		{
			$i = $usePageNumbers ? ($uriPage - 1) : ($uriPage - $perPage);
			if ($i <= 0 && $usePageNumbers) {
				$i = 1;
			}
			if ($i <= 0 && !empty($this->first_url))
			{
				$href = $firstHref;
			}
			else
			{
				$seg = ($i == $basePage && $usePageNumbers) ? '' : ($this->prefix . rawurlencode((string)$i) . $this->suffix);
				$href = $this->appendExtra($baseUrl . $seg, $extraQuery);
			}
			$output .= $this->prev_tag_open . '<a ' . $anchorAttr . 'href="' . $this->esc($href) . '">' . $this->esc($this->prev_link) . '</a>' . $this->prev_tag_close;
		}
		else
		{
			$output .= $this->disable_tag . '<a ' . $anchorAttr . 'href="javascript:;">' . $this->esc($this->prev_link) . '</a>' . $this->prev_tag_close;
		}

		// Render the pages
		if ($this->display_pages !== FALSE)
		{
			for ($loop = $start; $loop <= $end; $loop++)
			{
				if ($usePageNumbers)
				{
					$i = $loop;
				}
				else
				{
					$i = ($loop * $perPage) - $perPage;
				}

				if ($i >= $basePage)
				{
					if ($curPage == $loop)
					{
						$output .= $this->cur_tag_open . $this->esc((string)$loop) . $this->cur_tag_close;
					}
					else
					{
						if ($loop == 1 && $usePageNumbers)
						{
							$href = $this->first_url !== '' ? $firstHref : $this->appendExtra($baseUrl, $extraQuery);
						}
						else
						{
							$seg = $this->prefix . rawurlencode((string)$i) . $this->suffix;
							$href = $this->appendExtra($baseUrl . $seg, $extraQuery);
						}
						$output .= $this->num_tag_open . '<a ' . $anchorAttr . 'href="' . $this->esc($href) . '">' . $this->esc((string)$loop) . '</a>' . $this->num_tag_close;
					}
				}
			}
		}

		// Render the "next" link
		if ($this->next_link !== FALSE && $curPage < $numPages)
		{
			$i = $usePageNumbers ? ($curPage + 1) : ($curPage * $perPage);
			$seg = $this->prefix . rawurlencode((string)$i) . $this->suffix;
			$href = $this->appendExtra($baseUrl . $seg, $extraQuery);
			$output .= $this->next_tag_open . '<a ' . $anchorAttr . 'href="' . $this->esc($href) . '">' . $this->esc($this->next_link) . '</a>' . $this->next_tag_close;
		}
		else
		{
			$output .= $this->disable_tag . '<a ' . $anchorAttr . 'href="javascript:;">' . $this->esc($this->next_link) . '</a>' . $this->next_tag_close;
		}

		// Render the "Last" link
		if ($this->last_link !== FALSE && ($curPage + $numLinks) < $numPages && $this->first_last_link !== FALSE)
		{
			$i = $usePageNumbers ? $numPages : (($numPages * $perPage) - $perPage);
			$seg = $this->prefix . rawurlencode((string)$i) . $this->suffix;
			$href = $this->appendExtra($baseUrl . $seg, $extraQuery);
			$output .= $this->last_tag_open . '<a ' . $anchorAttr . 'href="' . $this->esc($href) . '">' . $this->esc($this->last_link) . '</a>' . $this->last_tag_close;
		}

		if ($this->display_total_page !== FALSE && $totalRows > 0)
		{
			$output .= $this->total_page_tag_open . (int)$numPages . $this->total_page_tag_close;
		}

		return $this->full_tag_open . $output . $this->full_tag_close;
	}

	private function appendExtra($url, $extra)
	{
		if ($extra === '') {
			return $url;
		}
		$q = ltrim($extra, '&');
		if ($q === '') {
			return $url;
		}
		$sep = (strpos($url, '?') !== false) ? '&' : '?';
		return rtrim($url, '&') . $sep . $q;
	}

	private function esc($value)
	{
		if (function_exists('h')) {
			return h($value);
		}
		if (is_array($value) || is_object($value) || $value === null) {
			return '';
		}
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
// END Pagination Class
