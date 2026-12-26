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
    	if (!is_string($dir) || !is_dir($dir)) {
    		return false;
    	}
    	$ds = defined('DS') ? DS : DIRECTORY_SEPARATOR;
    	$result = array('i' => 0, 'j' => 0);

        $dirs = @scandir($dir);
        if (!is_array($dirs)) {
            return false;
        }
        foreach ($dirs as $value) {
            if ($value == '.' || $value == '..') {
                continue;
            }
            $file = rtrim($dir, '/\\') . $ds . $value;
            if (is_link($file)) {
                $code = @unlink($file);
                if ($code) {
                    $result['i']++;
                } else {
                    $result['j']++;
                }
                continue;
            }
            if (is_dir($file)) {
                $sub = delRDirectory($file, $flag, $record);
                if ($record && is_array($sub)) {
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
        if (!is_string($folder) || $folder === '') {
            return false;
        }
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
        $info = pathinfo((string)$file);
        return isset($info['extension']) ? $info['extension'] : '';
    }
}

// Delete specific suffix file under a dir
if ( ! function_exists('deleteExtensionFiles')){
    function deleteExtensionFiles($dir, $extension) {
        if (!is_string($dir) || !is_dir($dir)) {
            return false;
        }
        $ds = defined('DS') ? DS : DIRECTORY_SEPARATOR;
        $dirs = @scandir($dir);
        if (!is_array($dirs)) {
            return false;
        }
        $exceptDirs = array('.', '..');
        foreach ($dirs as $key => $value) {
            if (!in_array($value, $exceptDirs, true)) {
                $fullPath = rtrim($dir, '/\\') . $ds . $value;
                if (is_link($fullPath)) {
                    continue;
                }
                if (is_dir($fullPath)) {
                    deleteExtensionFiles($fullPath, $extension);
                } else {
                    $ext = getExtension($value);
                    if ($ext == $extension) {
                       @unlink($fullPath);
                    }
                }
            }
        }
        return true;
    }
}

// Delete .svn recursively under a specific directory
if ( ! function_exists('deleteSVN')){
    function deleteSVN($dir) {
        if (!is_string($dir) || !is_dir($dir)) {
            return;
        }
        $ds = defined('DS') ? DS : DIRECTORY_SEPARATOR;
        $dirs = @scandir($dir);
        if (!is_array($dirs)) {
            return;
        }
        $exceptDirs = array('.',  '..');
        foreach ($dirs as $key => $value) {
            if (!in_array($value, $exceptDirs, true)) {
    			$name = rtrim($dir, '/\\') . $ds . $value;
    			if (is_link($name)) {
    				continue;
    			}
    			if ($value == '.svn'){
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
        if (!is_string($dir) || !is_dir($dir)) {
            return $files;
        }
        $ds = defined('DS') ? DS : DIRECTORY_SEPARATOR;
        $dirs = @scandir($dir);
        if (!is_array($dirs)) {
            return $files;
        }
        $exceptDirs = array('.',  '..', '.svn');
        foreach ($dirs as $key => $value) {
            if (!in_array($value, $exceptDirs, true)) {
                $fullPath = rtrim($dir, '/\\') . $ds . $value;
                if (is_link($fullPath)) {
                    continue;
                }
                if (is_dir($fullPath)) {
                    getExtensionFiles($fullPath, $extension);
                } else {
                    $ext = getExtension($value);
                    if ($ext == $extension) {
                       $files[] = $fullPath;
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
        if (!is_string($dir) || !is_dir($dir)) {
            return null;
        }

        $fileArr = scandir($dir);

        if (empty($fileArr)) {
            return null;
        }

        $files = array();
        foreach ($fileArr as $key => $value) {
            if ($value !== '.' && $value !== '..' && !is_dir($dir . DIRECTORY_SEPARATOR . $value)) {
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
        if (!is_string($dir) || !is_dir($dir)) {
            return false;
        }

        $fileArr = scandir($dir);

        if (empty($fileArr)) {
            return false;
        }

        foreach ($fileArr as $key => $value) {
            if ($value !== '.' && $value !== '..' && !is_dir($dir . DIRECTORY_SEPARATOR . $value)) {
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
    	if (is_link($dir)) {
    		@unlink($dir);
    	} else if (is_dir($dir)) {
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

if (!function_exists('xCopyNormalizePath')) {
    function xCopyNormalizePath($path) {
        $path = str_replace('\\', '/', (string)$path);
        if ($path === '') {
            return '';
        }
        if ($path[0] !== '/') {
            $cwd = str_replace('\\', '/', getcwd());
            $path = rtrim($cwd, '/') . '/' . $path;
        }
        $parts = explode('/', $path);
        $out = array();
        foreach ($parts as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $part;
        }
        return '/' . implode('/', $out);
    }
}

/**
 * 拷贝文件
 * $src:源目录名
 * $dst:目的目录名
 * $force:是否覆盖已存在文件
 */
if ( ! function_exists('xCopy')){
    function xCopy($src, $dst, $force = 1, $rel = '') {
    	if (!is_string($src) || !is_string($dst) || !is_dir($src) || is_link($src)) {
    		return 0;
    	}

    	$srcNorm = rtrim(xCopyNormalizePath($src), '/');
        $dstNorm = rtrim(xCopyNormalizePath($dst), '/');
        if ($srcNorm === '' || $dstNorm === '' || $dstNorm === $srcNorm || strpos($dstNorm . '/', $srcNorm . '/') === 0) {
            return 0;
        }
        if (!is_dir($dst)) {
            if (!@mkdir($dst, 0755, true) && !is_dir($dst)) {
                return 0;
            }
        }

		$files = @scandir($src);
        if (!is_array($files)) {
            return 0;
        }
        $ok = 1;
		foreach ($files as $file) {
			if ($file === '.' || $file === '..') {
				continue;
			}
            $lowerFile = strtolower($file);
            if ($lowerFile === '.git' || $lowerFile === '.htaccess') {
                continue;
            }
            $relPath = ($rel !== '' ? $rel . '/' : '') . $file;
            $relNorm = strtolower(str_replace('\\', '/', $relPath));
            if ($relNorm === 'conf/application.ini' || $relNorm === 'install/install.lock') {
                continue;
            }

            $sourcePath = rtrim($src, '/\\') . DIRECTORY_SEPARATOR . $file;
            $targetPath = rtrim($dst, '/\\') . DIRECTORY_SEPARATOR . $file;

            if (is_link($sourcePath)) {
                continue;
            }
            if (is_dir($sourcePath)) {
                if (!xCopy($sourcePath, $targetPath, $force, $relPath)) {
                    $ok = 0;
                }
            } else if (is_file($sourcePath)) {
                if ($force || !file_exists($targetPath)) {
                    if (!@copy($sourcePath, $targetPath)) {
                        $ok = 0;
                    }
                }
            }
		}
		return $ok;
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
 * 功能：下载远程图片保存到本地
 * 参数：文件url,保存文件目录,保存文件名称，使用的下载方式
 * 当保存文件名称为空时则使用远程文件原来的名称
*/
if ( ! function_exists('getImage')){
    function getImage($url, $save_dir='', $filename='', $type=0){
        if (!is_string($url) || trim($url) === ''){
    		return array('file_name' => '', 'save_path' => '', 'error' => 1);
    	}
        $url = trim($url);
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);
        if (!in_array($scheme, array('http', 'https'), true) || filter_var($url, FILTER_VALIDATE_URL) === false || !is_string($host) || $host === '') {
            return array('file_name' => '', 'save_path' => '', 'error' => 1);
        }

        $allowedExt = array('gif', 'jpg', 'jpeg', 'png');
        $filename = is_string($filename) ? trim($filename) : '';
        if ($filename !== '') {
            if (strpos($filename, '..') !== false || strpos($filename, '/') !== false || strpos($filename, '\\') !== false || strpos($filename, "\0") !== false || $filename[0] === '.') {
                return array('file_name' => '', 'save_path' => '', 'error' => 3);
            }
            $ext = strtolower(getExtension($filename));
            if (!in_array($ext, $allowedExt, true)) {
                return array('file_name' => '', 'save_path' => '', 'error' => 3);
            }
            $basePart = substr($filename, 0, strrpos($filename, '.'));
            $basePart = preg_replace('/[^A-Za-z0-9_-]/', '_', $basePart);
            if ($basePart === '' || $basePart === null) {
                $basePart = (string)time();
            }
            $filename = $basePart . '.' . $ext;
        } else {
            $urlPath = (string)parse_url($url, PHP_URL_PATH);
            $ext = strtolower(getExtension($urlPath));
            if (!in_array($ext, $allowedExt, true)) {
                $ext = 'jpg';
            }
            $filename = time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
        }

    	if (!is_string($save_dir) || trim($save_dir) === ''){
    		$save_dir = './';
    	}
        $save_dir = rtrim($save_dir, '/\\');
        if ($save_dir === '') {
            $save_dir = '/';
        }
    	if (!is_dir($save_dir) && !@mkdir($save_dir, 0755, true)) {
    		return array('file_name' => '', 'save_path' => '', 'error' => 5);
    	}
        $saveDirReal = realpath($save_dir);
        if ($saveDirReal === false || !is_dir($saveDirReal)) {
            return array('file_name' => '', 'save_path' => '', 'error' => 5);
        }

        $img = false;
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt_array($ch, array(
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => 1,
                CURLOPT_FOLLOWLOCATION => 0,
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ));
            if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            }
            $img = curl_exec($ch);
            $curlErr = curl_errno($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if (PHP_VERSION_ID < 80500) {
                curl_close($ch);
            }
            unset($ch);
            if ($curlErr !== 0 || !is_string($img) || ($httpCode !== 0 && ($httpCode < 200 || $httpCode >= 300))) {
                $img = false;
            }
        } else {
            $ctx = stream_context_create(array(
                'http' => array('timeout' => 30, 'follow_location' => 0, 'ignore_errors' => false, 'protocol_version' => 1.1),
                'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
            ));
            $img = @file_get_contents($url, false, $ctx);
        }

        if (!is_string($img) || $img === '' || strlen($img) > 20 * 1024 * 1024) {
            return array('file_name' => '', 'save_path' => '', 'error' => 4);
        }

        $info = function_exists('getimagesizefromstring') ? @getimagesizefromstring($img) : false;
        if (!is_array($info) || !isset($info[2]) || !in_array($info[2], array(IMAGETYPE_GIF, IMAGETYPE_JPEG, IMAGETYPE_PNG), true)) {
            return array('file_name' => '', 'save_path' => '', 'error' => 6);
        }
        $realExt = ($info[2] === IMAGETYPE_GIF) ? 'gif' : (($info[2] === IMAGETYPE_PNG) ? 'png' : 'jpg');
        $dotPos = strrpos($filename, '.');
        $filename = ($dotPos !== false ? substr($filename, 0, $dotPos) : $filename) . '.' . $realExt;

        $targetPath = $saveDirReal . DIRECTORY_SEPARATOR . $filename;
        if (realpath(dirname($targetPath)) !== $saveDirReal) {
            return array('file_name' => '', 'save_path' => '', 'error' => 3);
        }

        $fp = @fopen($targetPath, 'wb');
        if ($fp === false) {
            return array('file_name' => '', 'save_path' => '', 'error' => 5);
        }
        $totalLen = strlen($img);
        $written = 0;
        while ($written < $totalLen) {
            $n = fwrite($fp, substr($img, $written, 65536));
            if ($n === false || $n === 0) {
                break;
            }
            $written += $n;
        }
        fclose($fp);
        if ($written !== $totalLen) {
            @unlink($targetPath);
            return array('file_name' => '', 'save_path' => '', 'error' => 4);
        }

        return array('file_name' => $filename, 'save_path' => $targetPath, 'error' => 0);
    }
}
// 下载文件
if ( ! function_exists('download')){
    function download($dir, $name, $realname = ''){
        $sendNotFound = function () {
            if (!headers_sent()) {
                if (function_exists('http_response_code')) {
                    http_response_code(404);
                }
                header('Content-type: text/html; charset=utf-8');
            }
            echo 'File not found!';
            return false;
        };

        if (!is_string($dir) || !is_string($name) || $name === '' || strpos($name, "\0") !== false) {
            return $sendNotFound();
        }
        $dirReal = realpath($dir);
        if ($dirReal === false || !is_dir($dirReal)) {
            return $sendNotFound();
        }
        $prefix = rtrim($dirReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $targetReal = realpath($prefix . ltrim($name, '/\\'));
        if ($targetReal === false || !is_file($targetReal) || strpos($targetReal, $prefix) !== 0) {
            return $sendNotFound();
        }

        $realname = ($realname !== '' && $realname !== null && is_scalar($realname)) ? (string)$realname : basename($targetReal);
        $realname = basename(str_replace('\\', '/', $realname));
        $realname = str_replace(array("\r", "\n", "\0", '"'), '', $realname);
        if ($realname === '') {
            $realname = basename($targetReal);
        }
        $asciiName = preg_replace('/[^A-Za-z0-9._-]/', '_', $realname);
        if (!is_string($asciiName) || $asciiName === '') {
            $asciiName = 'download';
        }

        $fileSize = filesize($targetReal);
        if (!headers_sent()) {
            header('Content-type: application/octet-stream');
            header('X-Content-Type-Options: nosniff');
            header('Accept-Ranges: bytes');
            header('Content-Length: ' . (int)$fileSize);
            header('Accept-Length: ' . (int)$fileSize);
            header("Content-Disposition: attachment; filename=\"" . $asciiName . "\"; filename*=UTF-8''" . rawurlencode($realname));
        }

        $fp = @fopen($targetReal, 'rb');
        if ($fp === false) {
            return $sendNotFound();
        }
        while (!feof($fp)) {
            $chunk = fread($fp, 65536);
            if ($chunk === false) {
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
        $result = '0 B';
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
