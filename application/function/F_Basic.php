<?php
/**
 * File: F_Basic.php
 * Functionality: Global basic functions
 */
if (!defined('CHARSET')) {
	define('CHARSET', 'utf-8');
}

function createGateWayPOST($url, $postData) {
	header("Content-type: text/html; charset=utf-8");
	$html = "<html><head><meta charset='utf-8'></head><body>";
	$html .= "<form id='xitouGateway' name='testGateway' action='" . h($url) . "' method='post'>";
	foreach ($postData as $key => $value) {
		$html .= "<input type='hidden' name='" . h($key) . "' value='" . h($value) . "'/>";
	}
	$html .= "<input type='submit' style='display:none;' value='submit'></form>";
	$html .= "<script>document.forms['testGateway'].submit();</script>";
	$html .= "</body></html>";
	echo $html;
	exit;
}

if (!function_exists('h')) {
	/**
	 * Escape a value for HTML text/attribute context.
	 */
	function h($value) {
		if (is_array($value) || is_object($value)) {
			return '';
		}
		if ($value === null || $value === false) {
			return '';
		}
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}

if (!function_exists('exif_imagetype')) {
	function exif_imagetype($file) {
		$info = @getimagesize($file);
		return is_array($info) ? $info[2] : false;
	}
}

if (!function_exists('is_php')) {
	function is_php($version) {
		static $_is_php;
		$version = (string)$version;
		if (!isset($_is_php[$version])) {
			$_is_php[$version] = version_compare(PHP_VERSION, $version, '>=');
		}
		return $_is_php[$version];
	}
}

if (!function_exists('log_message')) {
	function log_message($level, $msg) {
		if (defined('LOG_FILE')) {
			$dir = dirname(LOG_FILE);
			if (!is_dir($dir)) @mkdir($dir, 0755, true);
			@file_put_contents(LOG_FILE, date('Y-m-d H:i:s') . ' [' . $level . '] ' . str_replace(array("\r", "\n"), ' ', (string)$msg) . PHP_EOL, FILE_APPEND | LOCK_EX);
		}
		return true;
	}
}

// 仅保留用于极个别兼容场景的基础字符串清洗，SQL 安全由 Model 参数绑定保障
if (!function_exists('filter')) {
	function filter($content) {
		if (!is_string($content)) {
			return is_scalar($content) ? (string)$content : '';
		}
		return str_replace("\0", '', $content);
	}
}

if (!function_exists('filterStr')) {
	function filterStr($arr) {
		if (!isset($arr)) {
			return null;
		}
		if (is_array($arr)) {
			$out = array();
			foreach ($arr as $k => $v) {
				if (is_string($v)) {
					$out[$k] = filter($v);
				} elseif (is_scalar($v)) {
					$out[$k] = (string)$v;
				} elseif (is_array($v)) {
					$out[$k] = filterStr($v);
				}
			}
			return $out;
		}
		if (!is_scalar($arr)) {
			return null;
		}
		return filter((string)$arr);
	}
}

if (!function_exists('stripHTML')) {
	function stripHTML($content, $xss = true) {
		if (!is_string($content)) {
			return is_scalar($content) ? (string)$content : '';
		}
		// 循环剥离嵌套标签，避免 <<script>script> 被单次替换后还原
		$prev = null;
		$cur = $content;
		$i = 0;
		while ($cur !== $prev && $i < 10) {
			$prev = $cur;
			$cur = strip_tags($cur);
			$i++;
		}
		if ($xss) {
			$cur = preg_replace('/(?:javascript|vbscript)\s*:/i', '', $cur);
			$cur = preg_replace('/\son\w+\s*=/i', ' ', $cur);
		}
		return $cur;
	}
}

if (!function_exists('removeXSS')) {
	function removeXSS($val) {
		return stripHTML((string)$val, true);
	}
}

if (!function_exists('stripSQLChars')) {
	function stripSQLChars($str) {
		// 历史遗留函数保留签名，不再用于入参消毒；SQL 注入防护统一走预处理绑定
		return is_string($str) ? $str : (string)$str;
	}
}

if (!function_exists('cleanHtml')) {
	/**
	 * Whitelist HTML sanitizer using DOMDocument (LIBXML_NONET).
	 * Only safe formatting tags/attributes are preserved; scripts, event handlers,
	 * javascript: URLs and dangerous CSS are removed.
	 */
	function cleanHtml($html) {
		if (!is_string($html) || trim($html) === '') {
			return '';
		}
		if (!class_exists('DOMDocument')) {
			return stripHTML($html, true);
		}
		$allowedTags = array(
			'p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup',
			'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code',
			'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
			'a', 'img', 'hr', 'font'
		);
		$dropWithContent = array(
			'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
			'form', 'input', 'button', 'textarea', 'select', 'option', 'link', 'meta', 'base', 'svg', 'math', 'noscript'
		);
		$globalAttrs = array('title', 'style');
		$tagAttrs = array(
			'a' => array('href', 'target'),
			'img' => array('src', 'alt', 'width', 'height'),
			'td' => array('colspan', 'rowspan', 'align'),
			'th' => array('colspan', 'rowspan', 'align'),
			'p' => array('align'),
			'div' => array('align'),
			'font' => array('color'),
		);
		$allowedCssProps = array('color', 'background-color', 'text-align', 'font-weight', 'font-size', 'text-decoration');

		$prevLibxml = libxml_use_internal_errors(true);
		$dom = new DOMDocument('1.0', 'UTF-8');
		$wrapped = '<div id="zfaka-sanitize-root">' . $html . '</div>';
		$ok = $dom->loadHTML('<?xml encoding="utf-8" ?>' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($prevLibxml);
		if (!$ok) {
			return h($html);
		}

		$root = $dom->getElementById('zfaka-sanitize-root');
		if (!$root) {
			// loadHTML 可能把包裹节点放在 body 内
			$divs = $dom->getElementsByTagName('div');
			foreach ($divs as $d) {
				if ($d->getAttribute('id') === 'zfaka-sanitize-root') {
					$root = $d;
					break;
				}
			}
		}
		if (!$root) {
			return h($html);
		}

		$sanitizeStyle = function ($style) use ($allowedCssProps) {
			$out = array();
			foreach (explode(';', (string)$style) as $decl) {
				$pos = strpos($decl, ':');
				if ($pos === false) continue;
				$prop = strtolower(trim(substr($decl, 0, $pos)));
				$val = trim(substr($decl, $pos + 1));
				if (!in_array($prop, $allowedCssProps, true)) continue;
				if (preg_match('/(expression|javascript|vbscript|url\s*\(|@import|behavior)/i', $val)) continue;
				if (!preg_match('/^[a-zA-Z0-9#.,%\s-]+$/', $val)) continue;
				$out[] = $prop . ':' . $val;
			}
			return implode(';', $out);
		};

		$sanitizeUrl = function ($url, $allowMailto = false) {
			$url = trim((string)$url);
			// 去除控制字符与空白混淆（如 java\nscript:）
			$compact = preg_replace('/[\x00-\x20]+/', '', $url);
			if ($compact === '') return '';
			if (preg_match('/^(https?:\/\/|\/(?!\/)|#)/i', $compact)) {
				return $url;
			}
			if ($allowMailto && stripos($compact, 'mailto:') === 0) {
				return $url;
			}
			return '';
		};

		$cleanNode = function ($node) use (&$cleanNode, $allowedTags, $dropWithContent, $globalAttrs, $tagAttrs, $sanitizeStyle, $sanitizeUrl) {
			$children = array();
			foreach (iterator_to_array($node->childNodes) as $child) {
				$children[] = $child;
			}
			foreach ($children as $child) {
				if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
					continue;
				}
				if ($child->nodeType !== XML_ELEMENT_NODE) {
					$node->removeChild($child);
					continue;
				}
				$tag = strtolower($child->nodeName);
				if (in_array($tag, $dropWithContent, true)) {
					$node->removeChild($child);
					continue;
				}
				$cleanNode($child);
				if (!in_array($tag, $allowedTags, true)) {
					// 非白名单标签解包，仅保留其已清洗的子节点
					while ($child->firstChild) {
						$node->insertBefore($child->firstChild, $child);
					}
					$node->removeChild($child);
					continue;
				}
				$attrs = array();
				if ($child->hasAttributes()) {
					foreach ($child->attributes as $attr) {
						$attrs[] = $attr->nodeName;
					}
				}
				$allowedHere = array_merge($globalAttrs, isset($tagAttrs[$tag]) ? $tagAttrs[$tag] : array());
				foreach ($attrs as $attrName) {
					$lowerAttr = strtolower($attrName);
					if (strpos($lowerAttr, 'on') === 0 || $lowerAttr === 'srcset' || !in_array($lowerAttr, $allowedHere, true)) {
						$child->removeAttribute($attrName);
						continue;
					}
					if ($lowerAttr === 'style') {
						$s = $sanitizeStyle($child->getAttribute($attrName));
						if ($s === '') {
							$child->removeAttribute($attrName);
						} else {
							$child->setAttribute('style', $s);
						}
					} elseif ($lowerAttr === 'href') {
						$u = $sanitizeUrl($child->getAttribute($attrName), true);
						if ($u === '') {
							$child->removeAttribute($attrName);
						} else {
							$child->setAttribute('href', $u);
						}
					} elseif ($lowerAttr === 'src') {
						$u = $sanitizeUrl($child->getAttribute($attrName), false);
						if ($u === '') {
							$node->removeChild($child);
							break;
						} else {
							$child->setAttribute('src', $u);
						}
					} elseif (in_array($lowerAttr, array('width', 'height', 'colspan', 'rowspan'), true)) {
						if (!ctype_digit((string)$child->getAttribute($attrName))) {
							$child->removeAttribute($attrName);
						}
					} elseif ($lowerAttr === 'target') {
						$child->setAttribute('target', '_blank');
						$child->setAttribute('rel', 'noopener noreferrer');
					}
				}
			}
		};

		$cleanNode($root);
		$out = '';
		foreach ($root->childNodes as $child) {
			$out .= $dom->saveHTML($child);
		}
		return $out;
	}
}

if (!function_exists('redirect')) {
	function redirect($URL = '', $second = 0) {
		$URL = is_string($URL) && $URL !== '' ? $URL : '/';
		$URL = str_replace(array("\r", "\n"), '', $URL);
		header('Location: ' . $URL, TRUE, 302);
		exit;
	}
}

if (!function_exists('calculateTime')) {
	function calculateTime() {
		return microtime(true);
	}
}

if (!function_exists('cutstr')) {
	function cutstr($string, $length, $dot = ' ...') {
		$string = (string)$string;
		if (function_exists('mb_strimwidth')) {
			return mb_strimwidth($string, 0, $length, $dot, 'UTF-8');
		}
		if (strlen($string) <= $length) return $string;
		return substr($string, 0, max(0, (int)$length - strlen($dot))) . $dot;
	}
}

if (!function_exists('cn_json_encode')) {
	function cn_json_encode($array) {
		return urlencode(json_encode($array));
	}
}

if (!function_exists('cn_json_decode')) {
	function cn_json_decode($string) {
		return json_decode(urldecode((string)$string), true);
	}
}

if (!function_exists('jsRedirect')) {
	function jsRedirect($url, $die = true) {
		$url = is_string($url) ? str_replace(array("\r", "\n"), '', $url) : '/';
		echo '<script type="text/javascript">window.location.href=' . json_encode($url) . ';</script>';
		if ($die) {
			exit;
		}
	}
}

if (!function_exists('passwordLegacy')) {
	function passwordLegacy($password, $secret = '') {
		$secret = (string)$secret;
		return md5(md5(trim((string)$password)) . $secret . 'onepeople');
	}
}

if (!function_exists('password')) {
	/**
	 * Create a strong bcrypt password hash structure for admin storage.
	 */
	function password($password, $secret = '') {
		if ($secret !== '') {
			return passwordLegacy($password, $secret);
		}
		return array(
			'secret' => '',
			'password' => password_hash((string)$password, PASSWORD_DEFAULT),
		);
	}
}

if (!function_exists('verifyPasswordHash')) {
	/**
	 * Verify password against bcrypt or legacy unsalted/weak-salted MD5.
	 * Returns 'rehash' if legacy hash matched and should be upgraded.
	 */
	function verifyPasswordHash($password, $hash, $secret = '') {
		$hash = (string)$hash;
		if ($hash === '') return false;
		if (strpos($hash, '$2y$') === 0 || strpos($hash, '$2a$') === 0 || strpos($hash, '$argon2') === 0) {
			return password_verify((string)$password, $hash);
		}
		if (strlen($hash) === 32 && ctype_xdigit($hash)) {
			if ($secret !== '') {
				if (hash_equals(strtolower($hash), strtolower(passwordLegacy($password, $secret)))) {
					return 'rehash';
				}
			}
			if (hash_equals(strtolower($hash), strtolower(md5((string)$password)))) {
				return 'rehash';
			}
		}
		return false;
	}
}

if (!function_exists('templateTag')) {
	function templateTag($string, $params = array()) {
		$matchs = array();
		preg_match_all('/\{(.+?)\}/', (string)$string, $matchs);
		$froms = $tos = array();
		foreach ($matchs[1] as $match) {
			if (isset($params[$match])) {
				$froms[] = '{' . $match . '}';
				$tos[] = $params[$match];
			}
		}
		return str_replace($froms, $tos, $string);
	}
}

if (!function_exists('diffBetweenDays')) {
	function diffBetweenDays($day1, $day2) {
		$second1 = is_numeric($day1) ? (int)$day1 : strtotime($day1);
		$second2 = is_numeric($day2) ? (int)$day2 : strtotime($day2);
		return floor(($second1 - $second2) / 86400);
	}
}

if (!function_exists('paramscreate')) {
	function paramscreate($action, $url) {
		$str = $action;
		if (is_string($url) && strlen($url) > 0) {
			$str .= '?referer_url=' . urlencode($url);
		}
		return $str;
	}
}

if (!function_exists('safeLocalUrl')) {
	/**
	 * Only allow local relative redirect URLs (start with single / and contain no backslashes/control chars).
	 */
	function safeLocalUrl($url, $fallback = '/') {
		if (!is_string($url) || $url === '') return $fallback;
		$decoded = $url;
		for ($i = 0; $i < 2; $i++) {
			$tmp = rawurldecode($decoded);
			if ($tmp === $decoded) break;
			$decoded = $tmp;
		}
		if ($url[0] !== '/' || $decoded === '' || $decoded[0] !== '/' || strpos($url, '//') === 0 || strpos($decoded, '//') === 0 || strpos($url, '\\') !== false || strpos($decoded, '\\') !== false) {
			return $fallback;
		}
		if (preg_match('/[\x00-\x1F]/', $decoded)) {
			return $fallback;
		}
		return str_replace(array("\r", "\n"), '', $url);
	}
}

if (!function_exists('rateLimitFile')) {
	function rateLimitFile($action, $identity) {
		$dir = (defined('TEMP_PATH') ? TEMP_PATH : sys_get_temp_dir() . '/') . 'ratelimit/';
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		return $dir . substr(hash('sha256', $action . '|' . $identity), 0, 40) . '.json';
	}
}

if (!function_exists('rateLimitGetCount')) {
	function rateLimitGetCount($action, $maxAttempts, $windowSeconds, $identity = '') {
		$file = rateLimitFile($action, $identity);
		if (!is_file($file)) return 0;
		$fp = @fopen($file, 'rb');
		if (!$fp) return 0;
		@flock($fp, LOCK_SH);
		$content = stream_get_contents($fp);
		@flock($fp, LOCK_UN);
		fclose($fp);
		$data = json_decode((string)$content, true);
		if (!is_array($data) || !isset($data['start'], $data['count'])) return 0;
		if ($data['start'] + (int)$windowSeconds <= time()) return 0;
		return (int)$data['count'];
	}
}

if (!function_exists('rateLimitHit')) {
	function rateLimitHit($action, $windowSeconds = 600, $identity = '') {
		$file = rateLimitFile($action, $identity);
		$fp = @fopen($file, 'c+');
		if (!$fp) return 0;
		if (!@flock($fp, LOCK_EX)) {
			fclose($fp);
			return 0;
		}
		$content = stream_get_contents($fp);
		$data = json_decode((string)$content, true);
		$now = time();
		if (!is_array($data) || !isset($data['start']) || ($data['start'] + (int)$windowSeconds <= $now)) {
			$data = array('start' => $now, 'count' => 0);
		}
		$data['count'] = (int)$data['count'] + 1;
		rewind($fp);
		ftruncate($fp, 0);
		fwrite($fp, json_encode($data));
		fflush($fp);
		@flock($fp, LOCK_UN);
		fclose($fp);
		return (int)$data['count'];
	}
}

if (!function_exists('rateLimitReset')) {
	function rateLimitReset($action, $identity = '') {
		$file = rateLimitFile($action, $identity);
		if (is_file($file)) {
			@unlink($file);
		}
	}
}
