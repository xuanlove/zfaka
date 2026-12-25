<?php
/**
 * File: F_File.php
 * Functionality: Extra file functions
 * Author: 资料空白
 * Date: 2016-11-11再整理
 */
/*
 * ============== Delete a dir recursively ==============
 *
 * Note: Don't miss dir path ! 
  if flag = true, delete top dir as well
  if record = true, return success and failure count
 *
 * ===============================================
 */
if ( ! function_exists('delRDirectory')){
    function delRDirectory($dir, $flag = true, $record = false) {
    	if(!is_string($dir) || $dir === '' || !is_dir($dir) || is_link($dir)){
    		return false;
    	}

    	$result = array('i' => 0, 'j' => 0);
        $dirs = @scandir($dir);
        if (!is_array($dirs)) {
            return false;
        }
        foreach ($dirs as $value) {
            if ($value == '.' || $value == '..') {
                continue;
            }
            $file = rtrim($dir, '/\\') . DS . $value;
            if (!is_link($file) && is_dir($file)) {
                // 递归调用显式传递 $flag 与 $record，避免 $flag=false 时误删子目录本身
                $sub = delRDirectory($file, $flag, $record);
                if (is_array($sub) && isset($sub['i'], $sub['j'])) {
                    $result['i'] += (int)$sub['i'];
                    $result['j'] += (int)$sub['j'];
                }
            } else {
                $code = @unlink($file);
                if ($code) {
                    $result['i']++;
                } else {
                    $result['j']++;
                }
            }
        }

        if ($flag) {
            @rmdir($dir);
        }

    	return $result;
    }
}

/**
 *  Create folder recursively
 */
if ( ! function_exists('createRDir')){
    function createRDir($folder) {
        $reval = false;
        if (!file_exists($folder)) {
            @umask(0);
            preg_match_all('/([^\/]*)\/?/i', $folder, $atmp);
            $base = ($atmp[0][0] == '/') ? '/' : '';

            foreach ($atmp[1] AS $val) {
                if ('' != $val) {
                    $base .= $val;
                    if ('..' == $val || '.' == $val) {
                        $base .= '/';
                        continue;
                    }
                } else {
                    continue;
                }

                $base .= '/';

                if (!file_exists($base)) {
                    if (mkdir($base, 0777)) {
                        chmod($base, 0777);
                        $reval = true;
                    }
                }
            }
        } else {
            $reval = is_dir($folder);
        }

        clearstatcache();
        return $reval;
    }
}

// Get file extension
if ( ! function_exists('getExtension')){
    function getExtension($file) {
        $info = pathinfo(is_string($file) ? $file : '');
        return isset($info['extension']) ? (string)$info['extension'] : '';
    }
}

// Delete specific suffix file under a dir
if ( ! function_exists('deleteExtensionFiles')){
    function deleteExtensionFiles($dir, $extension) {
        if (!is_string($dir) || !is_dir($dir) || is_link($dir)) {
            return false;
        }
        $dirs = @scandir($dir);
        if (!is_array($dirs)) {
            return false;
        }
        $targetExt = strtolower(ltrim((string)$extension, '.'));
        if ($targetExt === '') {
            return false;
        }
        // Do not scan current and parent dir:
        $exceptDirs = array('.',  '..');
        foreach ($dirs as $key => $value) {
            if (!in_array($value, $exceptDirs, true)) {
                $fullPath = rtrim($dir, '/\\') . DS . $value;
                if (!is_link($fullPath) && is_dir($fullPath)) {
                    deleteExtensionFiles($fullPath, $targetExt);
                } elseif (strtolower(getExtension($value)) === $targetExt) {
                    // 使用目录内完整路径删除，避免误删当前工作目录同名文件
                    @unlink($fullPath);
                }
            }
        }
        return true;
    }
}

// Delete .svn recursively under a specific directory
if ( ! function_exists('deleteSVN')){
    function deleteSVN($dir) {
        $dirs = scandir($dir);
        // Do not scan current and parent dir:
        $exceptDirs = array('.',  '..');
        foreach ($dirs as $key => $value) {
            if (!in_array($value, $exceptDirs)) {
    			$name = $dir . DS . $value;
    			
    			if($value == '.svn'){
    				delRDirectory($name);
    			}else{
    				if (is_dir($name)) {
    					deleteSVN($name);
    				}
    			}
            }
        }
    }
}
// Get specific suffix files under a dir
if ( ! function_exists('getExtensionFiles')){
    function getExtensionFiles($dir, $extension) {
    	global $files;
        $dirs = scandir($dir);
        // Do not scan current and parent dir:
        $exceptDirs = array('.',  '..', '.svn');
        foreach ($dirs as $key => $value) {
            if (!in_array($value, $exceptDirs)) {
                if (is_dir($dir . DS . $value)) {
                    $dd = getExtensionFiles($dir . DS . $value, $extension);
                } else {
                    $ext = getExtension($value);
                    if ($ext == $extension) {
                       $files[] = $dir.DS.$value;
                    }
                }
            }
        }
    	
    	return $files;
    }
}

/**
 * 	Define function file_get_contents if not exists
 */
if (!function_exists('file_get_contents')) {
    function file_get_contents($file) {
        if (($fp = @fopen($file, 'rb')) === false) {
            return false;
        } else {
            $fileSize = @filesize($file);
            if ($fileSize) {
                $contents = fread($fp, $fileSize);
            } else {
                $contents = '';
            }

            fclose($fp);
            return $contents;
        }
    }
}


/**
 * 	Define function file_pet_contents if not exists
 */
if (!function_exists('file_put_contents')) {
    function file_put_contents($file, $data, $flag = '') {
        $contents = (is_array($data)) ? implode('', $data) : $data;

        if (trim($flag) == 'FILE_APPEND') {
            $mode = 'ab+';
        } else {
            $mode = 'wb';
        }

        if (($fp = @fopen($file, $mode)) === false) {
            return false;
        } else {
            $result = fwrite($fp, $contents);
            fclose($fp);

            return $result;
        }
    }
}


/**
 * 	获取一个目录下的所有文件, 不包括子目录
 */
if ( ! function_exists('getFilenames')){
    function getFilenames($dir) {
        if (!is_dir($dir)) {
            return null;
        }

        $fileArr = scandir($dir);

        if (empty($fileArr)) {
            return null;
        }

        $files = array();
        foreach ($fileArr as $key => $value) {
            if (!is_dir($value)) {
                $files[] = $value;
            }
        }

        clearstatcache();
        return $files;
    }
}
/**
 * 	判断一个目录下面是否有文件  
 */
if ( ! function_exists('checkFileExists')){
    function checkFileExists($dir) {
        if (!is_dir($dir)) {
            return false;
        }

        $fileArr = scandir($dir);

        if (empty($fileArr)) {
            return false;
        }

        foreach ($fileArr as $key => $value) {
            if (!is_dir($value)) {
                return true;
            }
        }
    	
        clearstatcache();
    	return false;
    }
}

/**
 *  将日志写入文件
 */
if ( ! function_exists('logger')){
    function logger($file, $msg) {
        $content = date('Y-m-d H:i:s') . ' ' . $msg . "\r\n";
        file_put_contents($file, $content, FILE_APPEND);
    }
}

// removes files and non-empty directories
if ( ! function_exists('rrmdir')){
    function rrmdir($dir) {
    	if (is_dir($dir)) {
    		$files = scandir($dir);
    		foreach ($files as $file)
    			if ($file != "." && $file != ".."){
    				rrmdir("$dir/$file");
    			}
    			rmdir($dir);
    	}else if (file_exists($dir)){
    		unlink($dir);
    	}
    }
}

// copies files and non-empty directories
if ( ! function_exists('rcopy')){
    function rcopy($src, $dst) {
    	if (file_exists($dst)){
    		rrmdir($dst);
    	}
    	
    	if (is_dir($src)) {
    		mkdir($dst);
    		$files = scandir($src);
    		foreach ($files as $file)
    		if ($file != "." && $file != ".."){
    			rcopy("$src/$file", "$dst/$file"); 
    		}
    	}else if (file_exists($src)){
    		copy($src, $dst);
    	}
    }
}

/**
 * 拷贝文件
 * $source:源目录名
 * $destination:目的目录名
 */
if ( ! function_exists('xCopy')){
    function xCopy($src, $dst, $force = 1) {
    	if (!is_string($src) || !is_string($dst) || $src === '' || $dst === '' || !is_dir($src) || is_link($src)) {
    		return 0;
    	}
		$srcRoot = realpath($src);
		if ($srcRoot === false) {
			return 0;
		}
		// 解析 $dst（即使尚不存在）的最近已存在祖先 realpath，防止 $dst 落在 $src 内部导致无限递归
		$checkPath = rtrim($dst, '/\\');
		$tailPath = '';
		while (!file_exists($checkPath) && !is_link($checkPath)) {
			$parentPath = dirname($checkPath);
			if ($parentPath === $checkPath || $checkPath === '') {
				break;
			}
			$tailPath = '/' . basename($checkPath) . $tailPath;
			$checkPath = $parentPath;
		}
		$existingReal = $checkPath !== '' ? realpath($checkPath) : false;
		if ($existingReal !== false) {
			$srcNorm = str_replace('\\', '/', $srcRoot);
			$dstNorm = rtrim(str_replace('\\', '/', $existingReal), '/') . $tailPath;
			if ($dstNorm === $srcNorm || strpos($dstNorm, rtrim($srcNorm, '/') . '/') === 0) {
				// 目标目录不能等于或位于源目录内，防止无限递归复制
				return 0;
			}
		}
    	if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)){
    		return 0;
    	}

		$forceOverwrite = ((int)$force !== 0);
		$skipExact = array('conf/application.ini', 'install/install.lock', 'install/.htaccess');
		$copyNode = function ($fromDir, $toDir, $relPrefix) use (&$copyNode, $forceOverwrite, $skipExact) {
			$entries = @scandir($fromDir);
			if (!is_array($entries)) {
				return false;
			}
			foreach ($entries as $entry) {
				if ($entry === '.' || $entry === '..' || $entry === '.git' || $entry === '' || strpos($entry, "\0") !== false) {
					continue;
				}
				$rel = $relPrefix === '' ? $entry : $relPrefix . '/' . $entry;
				if (in_array(strtolower($rel), $skipExact, true)) {
					continue;
				}

				$fromPath = rtrim($fromDir, '/\\') . DS . $entry;
				$toPath = rtrim($toDir, '/\\') . DS . $entry;
				// 不跟随符号链接，防止源包或目标目录中的软链导致跨目录读写
				if (is_link($fromPath) || is_link($toPath)) {
					continue;
				}
				if (is_dir($fromPath)) {
					if (!is_dir($toPath) && !@mkdir($toPath, 0755, true) && !is_dir($toPath)) {
						return false;
					}
					if (!$copyNode($fromPath, $toPath, $rel)) {
						return false;
					}
				} elseif (is_file($fromPath)) {
					if (!$forceOverwrite && file_exists($toPath)) {
						continue;
					}
					if (!@copy($fromPath, $toPath)) {
						return false;
					}
				}
			}
			return true;
		};

		return $copyNode($srcRoot, $dst, '') ? 1 : 0;
    }
}

// 将指定目录下的所有文件[不包括文件夹]重命名为一个新的
if ( ! function_exists('xRename')){
    function xRename($dir, $newName){
    	$dirs = scandir($dir);
    	foreach ($dirs as $value) {
    		if ($value != '.' && $value != '..') {
    			$file = $dir . '/' . $value;
    			if (is_dir($file)) {
    				xRename($file, $newName);
    			} else {
    				rename($file, $dir.'/'.$newName);
    			}
    		}
    	}
    }
}

/**
 * 功能：php完美实现下载远程图片保存到本地
 * 参数：文件url,保存文件目录,保存文件名称，使用的下载方式
 * 当保存文件名称为空时则使用远程文件原来的名称
*/
if ( ! function_exists('getImage')){
    function getImage($url, $save_dir='', $filename='', $type=0){
        $url = is_string($url) ? trim($url) : '';
        $save_dir = is_string($save_dir) ? trim($save_dir) : '';
        $filename = is_string($filename) ? trim($filename) : '';
        $fail = function ($code) {
            return array('file_name' => '', 'save_path' => '', 'error' => (int)$code);
        };

        // 仅允许 http/https 协议且 URL 合法，拒绝 file:// 等本地协议
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return $fail(1);
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);
        if (!in_array($scheme, array('http', 'https'), true) || !is_string($host) || $host === '') {
            return $fail(1);
        }

        if ($save_dir === '') {
            $save_dir = './';
        }
        // 目录与文件名禁止路径穿越
        if (strpos($save_dir, '..') !== false || strpos($save_dir, "\0") !== false) {
            return $fail(5);
        }

        $allowedExt = array('gif', 'jpg', 'jpeg', 'png');
        if ($filename === '') {
            $urlPath = parse_url($url, PHP_URL_PATH);
            $ext = strtolower(pathinfo(is_string($urlPath) ? $urlPath : '', PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                return $fail(3);
            }
            $filename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        } else {
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if (strpos($filename, '..') !== false || strpos($filename, '/') !== false
                || strpos($filename, '\\') !== false || strpos($filename, "\0") !== false
                || basename($filename) !== $filename || !in_array($ext, $allowedExt, true)) {
                return $fail(3);
            }
        }

        if (!is_dir($save_dir) && !@mkdir($save_dir, 0755, true) && !is_dir($save_dir)) {
            return $fail(5);
        }
        if (!is_writable($save_dir)) {
            return $fail(5);
        }
        if (!function_exists('curl_init')) {
            return $fail(4);
        }

        // 统一使用 cURL，限制 http/https、超时、SSL 证书校验且不自动跟随重定向
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, 'ZFAKA-Image-Fetcher');
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        $img = curl_exec($ch);
        $curlErr = curl_errno($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80500) {
            // curl_close() 在 PHP 8.5 起弃用，CurlHandle 自动释放
            curl_close($ch);
        }

        if ($curlErr !== 0 || $httpCode < 200 || $httpCode >= 300 || !is_string($img) || $img === '' || strlen($img) > 20 * 1024 * 1024) {
            return $fail(4);
        }

        // 校验下载内容确实是图片
        if (function_exists('getimagesizefromstring')) {
            $imgInfo = @getimagesizefromstring($img);
            $allowedMime = array('image/gif', 'image/jpeg', 'image/png');
            if (!is_array($imgInfo) || empty($imgInfo['mime']) || !in_array(strtolower($imgInfo['mime']), $allowedMime, true)) {
                return $fail(4);
            }
        }

        $dirPrefix = rtrim($save_dir, '/\\');
        $savePath = ($dirPrefix === '' ? '' : $dirPrefix . '/') . $filename;
        $fp = @fopen($savePath, 'wb');
        if ($fp === false) {
            return $fail(5);
        }
        $imgLen = strlen($img);
        $written = 0;
        while ($written < $imgLen) {
            $n = fwrite($fp, substr($img, $written));
            if ($n === false || $n === 0) {
                break;
            }
            $written += $n;
        }
        fclose($fp);
        if ($written !== $imgLen) {
            @unlink($savePath);
            return $fail(5);
        }
        return array('file_name' => $filename, 'save_path' => $savePath, 'error' => 0);
    }
}
// 下载文件
if ( ! function_exists('download')){
    function download($dir, $name, $realname = ''){
        $dir = is_string($dir) ? $dir : '';
        $name = is_string($name) ? $name : '';
        $realname = is_string($realname) && $realname !== '' ? $realname : $name;

        // 仅允许纯 basename 文件名，禁止 ../、目录分隔符与空字节
        if ($name === '' || $name === '.' || $name === '..' || strpos($name, '..') !== false
            || strpos($name, '/') !== false || strpos($name, '\\') !== false
            || strpos($name, "\0") !== false || basename($name) !== $name || $dir === '') {
            if (!headers_sent()) {
                header("Content-type: text/html; charset=utf-8");
            }
            echo "File not found!";
            return false;
        }

        $baseDir = rtrim($dir, '/\\');
        $realDir = realpath($baseDir);
        $realFile = realpath($baseDir . DS . $name);
        if ($realDir === false || $realFile === false || !is_file($realFile) || dirname($realFile) !== $realDir) {
            if (!headers_sent()) {
                header("Content-type: text/html; charset=utf-8");
            }
            echo "File not found!";
            return false;
        }

        $realname = str_replace(array('"', "\r", "\n", "\0", '\\'), '', $realname);
        if ($realname === '') {
            $realname = 'download';
        }
        $asciiName = preg_replace('/[^A-Za-z0-9._-]/', '_', $realname);
        if (!is_string($asciiName) || $asciiName === '') {
            $asciiName = 'download';
        }
        $fileSize = (int)filesize($realFile);
        $fp = @fopen($realFile, 'rb');
        if ($fp === false) {
            return false;
        }

        if (!headers_sent()) {
            header("Content-type: application/octet-stream");
            header("Accept-Ranges: bytes");
            header("Content-Length: " . $fileSize);
            header("Content-Disposition: attachment; filename=\"" . $asciiName . "\"; filename*=UTF-8''" . rawurlencode($realname));
        }
        while (!feof($fp)) {
            $chunk = fread($fp, 8192);
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
        }
        fclose($fp);
        return true;
    }
}

// 获取中文文件名
if ( ! function_exists('getChineseFileName')){
    function getChineseFileName($file){
    	return mb_substr($file, mb_strrpos($file, '/')+1);
    }
}

/** 
* Converts bytes into human readable file size. 
* 
* @param string $bytes 
* @return string human readable file size (2,87 Мб)
* @author Mogilev Arseny 
*/ 
if ( ! function_exists('FileSizeConvert')){
	function FileSizeConvert($bytes)
	{
		$bytes = floatval($bytes);
			$arBytes = array(
				0 => array(
					"UNIT" => "TB",
					"VALUE" => pow(1024, 4)
				),
				1 => array(
					"UNIT" => "GB",
					"VALUE" => pow(1024, 3)
				),
				2 => array(
					"UNIT" => "MB",
					"VALUE" => pow(1024, 2)
				),
				3 => array(
					"UNIT" => "KB",
					"VALUE" => 1024
				),
				4 => array(
					"UNIT" => "B",
					"VALUE" => 1
				),
			);

		foreach($arBytes as $arItem)
		{
			if($bytes >= $arItem["VALUE"])
			{
				$result = $bytes / $arItem["VALUE"];
				$result = str_replace(".", "," , strval(round($result, 2)))." ".$arItem["UNIT"];
				break;
			}
		}
		return $result;
	}
}