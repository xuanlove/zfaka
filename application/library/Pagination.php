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

		if ($this->anchor_class != '')
		{
			$this->anchor_class = 'class="' . h((string)$this->anchor_class) . '" ';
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
				if (is_string($key) && isset($this->$key))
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
		$getPostStrs = '';
		if (is_array($this->get_post_params) && !empty($this->get_post_params))
		{
			$queryParams = array();
			foreach ($this->get_post_params as $key => $val)
			{
				if (is_scalar($key) && (is_scalar($val) || $val === null)) {
					$queryParams[(string)$key] = $val === null ? '' : (string)$val;
				}
			}
			if (!empty($queryParams)) {
				$getPostStrs = '&' . http_build_query($queryParams, '', '&');
			}
		}
		$this->Get_Post_Strs = $getPostStrs;

		$this->per_page = (int)$this->per_page;
		$this->total_rows = (int)$this->total_rows;
		// If our item count or per-page total is zero there is no need to continue.
		if ($this->total_rows <= 0 OR $this->per_page <= 0)
		{
			return '';
		}

		// Calculate the total number of pages
		$num_pages = (int)ceil($this->total_rows / $this->per_page);

		// Is there only one page? Hm... nothing more to do here then.
		if ($num_pages <= 1)
		{
			return '';
		}

		// Set the base page index for starting page number
		if ($this->use_page_numbers)
		{
			$base_page = 1;
		}
		else
		{
			$base_page = 0;
		}

		// Set current page to 1 if using page numbers instead of offset
		if ($this->use_page_numbers AND $this->cur_page == 0)
		{
			$this->cur_page = $base_page;
		}

		$this->num_links = (int)$this->num_links;

		if ($this->num_links < 1)
		{
			throw new \InvalidArgumentException('Your number of links must be a positive number.');
		}

		if ( ! is_numeric($this->cur_page))
		{
			$this->cur_page = $base_page;
		}
		$this->cur_page = (int)$this->cur_page;

		// Is the page number beyond the result range?
		// If so we show the last page
		if ($this->use_page_numbers)
		{
			if ($this->cur_page > $num_pages)
			{
				$this->cur_page = $num_pages;
			}
		}
		else
		{
			if ($this->cur_page > $this->total_rows)
			{
				$this->cur_page = ($num_pages - 1) * $this->per_page;
			}
		}

		$uri_page_number = $this->cur_page;

		if ( ! $this->use_page_numbers)
		{
			$this->cur_page = (int)floor(($this->cur_page/$this->per_page) + 1);
		}

		// Calculate the start and end numbers. These determine which number to start and end the digit links with
		$start = (($this->cur_page - $this->num_links) > 0) ? $this->cur_page - ($this->num_links - 1) : 1;
		$end   = (($this->cur_page + $this->num_links) < $num_pages) ? $this->cur_page + $this->num_links : $num_pages;

		$this->base_url = rtrim((string)$this->base_url) . '?' . rawurlencode((string)$this->query_string_segment) . '=';
		$firstBaseUrl = ($this->first_url == '') ? $this->base_url : (string)$this->first_url;

		// Render the "First" link
		$output = '';
		if  ($this->first_link !== FALSE AND $this->cur_page > ($this->num_links + 1) AND $this->first_last_link !== FALSE)
		{
			$href = $firstBaseUrl . $this->Get_Post_Strs;
			$output .= $this->first_tag_open.'<a '.$this->anchor_class.'href="' . h($href) . '">' . $this->first_link . '</a>'.$this->first_tag_close;
		}

		// Render the "previous" link
		if  ($this->prev_link !== FALSE AND $this->cur_page != 1)
		{
			if ($this->use_page_numbers)
			{
				$i = $uri_page_number - 1;
			}
			else
			{
				$i = $uri_page_number - $this->per_page;
			}

			if ($i == 0 && $this->first_url != '')
			{
				$href = (string)$this->first_url . $this->Get_Post_Strs;
				$output .= $this->prev_tag_open.'<a '.$this->anchor_class.'href="' . h($href) . '">' . $this->prev_link . '</a>'.$this->prev_tag_close;
			}
			else
			{
				$i = ($i == 0) ? '' : $this->prefix.$i.$this->suffix;
				$href = $this->base_url . $i . $this->Get_Post_Strs;
				$output .= $this->prev_tag_open.'<a '.$this->anchor_class.'href="' . h($href) . '">' . $this->prev_link . '</a>'.$this->prev_tag_close;
			}
		}else{
			$output .= $this->disable_tag.'<a '.$this->anchor_class.'href="javascript:;">' . $this->prev_link . '</a>'.$this->prev_tag_close;
		}

		// Render the pages
		if ($this->display_pages !== FALSE)
		{
			// Write the digit links
			for ($loop = $start - 1; $loop <= $end; $loop++)
			{
				if ($this->use_page_numbers)
				{
					$i = $loop;
				}
				else
				{
					$i = ($loop * $this->per_page) - $this->per_page;
				}

				if ($i >= $base_page)
				{
					if ($this->cur_page == $loop)
					{
						$output .= $this->cur_tag_open.$loop.$this->cur_tag_close; // Current page
					}
					else
					{
						$n = ($i == $base_page) ? '' : $i;

						if ($n == '' && $this->first_url != '')
						{
							$href = (string)$this->first_url . $this->Get_Post_Strs;
							$output .= $this->num_tag_open.'<a '.$this->anchor_class.'href="' . h($href) . '">' . $loop . '</a>'.$this->num_tag_close;
						}
						else
						{
							$n = ($n == '') ? '' : $this->prefix.$n.$this->suffix;
							$href = $this->base_url . $n . $this->Get_Post_Strs;
							$output .= $this->num_tag_open.'<a '.$this->anchor_class.'href="' . h($href) . '">' . $loop . '</a>'.$this->num_tag_close;
						}
					}
				}
			}
		}

		// Render the "next" link
		if ($this->next_link !== FALSE AND $this->cur_page < $num_pages)
		{
			if ($this->use_page_numbers)
			{
				$i = $this->cur_page + 1;
			}
			else
			{
				$i = ($this->cur_page * $this->per_page);
			}

			$href = $this->base_url . $this->prefix . $i . $this->suffix . $this->Get_Post_Strs;
			$output .= $this->next_tag_open.'<a '.$this->anchor_class.'href="' . h($href) . '">' . $this->next_link . '</a>'.$this->next_tag_close;
		}else{
			$output .= $this->disable_tag.'<a ' . $this->anchor_class . 'href="javascript:;">' . $this->next_link . '</a>'.$this->next_tag_close;
		}

		// Render the "Last" link
		if ($this->last_link !== FALSE AND ($this->cur_page + $this->num_links) < $num_pages AND $this->first_last_link !== FALSE)
		{
			if ($this->use_page_numbers)
			{
				$i = $num_pages;
			}
			else
			{
				$i = (($num_pages * $this->per_page) - $this->per_page);
			}
			$href = $this->base_url . $this->prefix . $i . $this->suffix . $this->Get_Post_Strs;
			$output .= $this->last_tag_open.'<a '.$this->anchor_class.'href="' . h($href) . '">' . $this->last_link . '</a>'.$this->last_tag_close;
		}

        // Render the Total Rows
        if ($this->display_total_page !== FALSE AND (int)$this->total_rows)
        {
            $total_page=(int)ceil($this->total_rows/$this->per_page);
			$output .= $this->total_page_tag_open.$total_page.$this->total_page_tag_close;
        }

		// Kill double slashes (不在已转义的查询参数中产生影响，因为参数已 urlencode)
		$output = preg_replace("#([^:])//+#", "\\1/", $output);

		// Add the wrapper HTML if exists
		$output = $this->full_tag_open.$output.$this->full_tag_close;

		return $output;
	}
}
// END Pagination Class
