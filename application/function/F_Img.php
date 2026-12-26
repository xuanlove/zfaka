<?php
/**
 * File: F_Img.php
 * Author: 资料空白
 * Date: 2016-11-11再整理
 */

 
/*
 *  Create thumb
 *  @access public
 *  $sourceImg: source image
 *  $destination: 保存的目标路径
 *  $saveName: 保存的新图片名
 *  $targetWidth  缩略图宽度
 *  $targetHeight 缩略图高度
 *  @return full path + file name if success 
 *  Remark: 该函数使用的 getExtension 与 createRDir 存在于 F_File.php 中
 */
if ( ! function_exists('createThumb')){
	function createThumb($source, $destination, $saveName, $targetWidth, $targetHeight){
		if (!is_string($source) || !is_file($source) || !is_string($destination) || $destination === '') {
			return 'Invalid source image !';
		}
		$targetWidth = (int)$targetWidth;
		$targetHeight = (int)$targetHeight;
		if ($targetWidth <= 0 || $targetHeight <= 0) {
			return 'Invalid target size !';
		}

		$originalSize = @getimagesize($source);
		if (!is_array($originalSize) || !isset($originalSize[0]) || !isset($originalSize[1]) || $originalSize[0] <= 0 || $originalSize[1] <= 0) {
			return 'Invalid source image !';
		}
		
		$targetSize = setWidthHeight($originalSize[0], $originalSize[1], $targetWidth, $targetHeight);
		if (!is_array($targetSize) || $targetSize[0] <= 0 || $targetSize[1] <= 0) {
			return 'Invalid target size !';
		}
		
		$ext = strtolower(getExtension($source));
		if ($ext === 'jpg' || $ext === 'jpeg') {
			$src = @imagecreatefromjpeg($source);
		} elseif ($ext == 'gif'){
			$src = @imagecreatefromgif($source);
		}elseif ($ext == 'png'){
			$src = @imagecreatefrompng($source);
		}else{
			return 'Unknow image type !';
		}
		if ($src === false) {
			return 'Unknow image type !';
		}

		$dst = @imagecreatetruecolor($targetSize[0], $targetSize[1]);
		if ($dst === false) {
			if (PHP_VERSION_ID < 80500) {
				@imagedestroy($src);
			}
			return 'Fail to create thumb !';
		}

		if ($ext === 'png' || $ext === 'gif') {
			imagealphablending($dst, false);
			imagesavealpha($dst, true);
		}
		imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetSize[0], $targetSize[1], (int)$originalSize[0], (int)$originalSize[1]);
		
		if (!file_exists($destination)) {
			if (!createRDir($destination)) {
				if (PHP_VERSION_ID < 80500) {
					@imagedestroy($dst);
					@imagedestroy($src);
				}
				return 'Unabled to create destination folder !';
			}
		}
		
		$thumbName = rtrim($destination, '/\\') . '/' . $saveName . '.' . $ext;
		
		if ($ext == 'gif') {
			$saved = @imagegif($dst, $thumbName);
		} else if ($ext == 'png') {
			$saved = @imagepng($dst, $thumbName);
		} else {
			$saved = @imagejpeg($dst, $thumbName, 100);
		}

		if (PHP_VERSION_ID < 80500) {
			@imagedestroy($dst);
			@imagedestroy($src);
		}
		if (!$saved) {
			return 'Fail to create thumb !';
		}
		return $thumbName;
	}
}

	/*
	 *  Set thumb image width and height
	 */
if ( ! function_exists('setWidthHeight')){
	function setWidthHeight($width, $height, $maxWidth, $maxHeight) {
		$width = (int)$width;
		$height = (int)$height;
		$maxWidth = (int)$maxWidth;
		$maxHeight = (int)$maxHeight;
		if ($width <= 0 || $height <= 0 || $maxWidth <= 0 || $maxHeight <= 0) {
			return array(0, 0);
		}
		$scale = min($maxWidth / $width, $maxHeight / $height, 1.0);
		$newWidth = (int)round($width * $scale);
		$newHeight = (int)round($height * $scale);
		return array(max(1, $newWidth), max(1, $newHeight));
	}
}

	/*
	 *  Functionality: Add watermark
	 *  @Params:
			$source: source img with path
			$destination: target img with path
			$watermarkPath: water mark img
		@Retrun: image with watermark
	 */
if ( ! function_exists('addWatermark')){
	function addWatermark($source, $destination, $watermarkPath){
		if (!is_string($source) || !is_file($source) || !is_string($watermarkPath) || !is_file($watermarkPath)) {
			return false;
		}
		$osize = @getimagesize($source);
		$wsize = @getimagesize($watermarkPath);
		if (!is_array($osize) || !is_array($wsize) || $osize[0] <= 0 || $osize[1] <= 0 || $wsize[0] <= 0 || $wsize[1] <= 0) {
			return false;
		}
		$owidth = (int)$osize[0];
		$oheight = (int)$osize[1];
		$width = $height = 300;
		$im = @imagecreatetruecolor($width, $height);
		if ($im === false) {
			return false;
		}
		$img_src = @imagecreatefromjpeg($source);
		$watermark = @imagecreatefrompng($watermarkPath);
		if ($img_src === false || $watermark === false) {
			if (PHP_VERSION_ID < 80500) {
				@imagedestroy($im);
				if ($img_src !== false) @imagedestroy($img_src);
				if ($watermark !== false) @imagedestroy($watermark);
			}
			return false;
		}
		imagecopyresampled($im, $img_src, 0, 0, 0, 0, $width, $height, $owidth, $oheight);
		$w_width = (int)$wsize[0];
		$w_height = (int)$wsize[1];
		$pos_x = max(0, $width - $w_width);
		$pos_y = max(0, $height - $w_height);
		imagecopy($im, $watermark, $pos_x, $pos_y, 0, 0, $w_width, $w_height);
		$ok = @imagejpeg($im, $destination, 100);
		if (PHP_VERSION_ID < 80500) {
			@imagedestroy($im);
			@imagedestroy($img_src);
			@imagedestroy($watermark);
		}
		return (bool)$ok;
	}
}

if ( ! function_exists('ImageToJPG')){
	function ImageToJPG($srcFile, $dstFile, $towidth, $toheight) 
	{ 
		if (!is_string($srcFile) || !is_file($srcFile)) {
			return false;
		}
		$quality = 80; 
		$towidth = (int)$towidth;
		$toheight = (int)$toheight;
		if ($towidth <= 0 || $toheight <= 0) {
			return false;
		}
		$data = @getimagesize($srcFile);
		if (!is_array($data) || !isset($data[2])) {
			return false;
		}

		$im = false;
		switch ($data[2]) 
		{ 
			case IMAGETYPE_GIF: 
				$im = @imagecreatefromgif($srcFile);
				break; 
			case IMAGETYPE_JPEG: 
				$im = @imagecreatefromjpeg($srcFile);
				break; 
			case IMAGETYPE_PNG:
				$im = @imagecreatefrompng($srcFile);
				break; 
			default:
				if (defined('IMAGETYPE_BMP') && $data[2] === IMAGETYPE_BMP && function_exists('imagecreatefrombmp')) {
					$im = @imagecreatefrombmp($srcFile);
				}
				break;
		}
		if ($im === false) {
			return false;
		}

		$srcW = @imagesx($im);
		$srcH = @imagesy($im);
		if (!$srcW || !$srcH || $srcW <= 0 || $srcH <= 0) {
			if (PHP_VERSION_ID < 80500) {
				@imagedestroy($im);
			}
			return false;
		}
		$dstX = $towidth;
		$dstY = $toheight;

		$ni = @imagecreatetruecolor($dstX, $dstY);
		if ($ni === false) {
			if (PHP_VERSION_ID < 80500) {
				@imagedestroy($im);
			}
			return false;
		}

		$ok = @imagecopyresampled($ni, $im, 0, 0, 0, 0, $dstX, $dstY, $srcW, $srcH) && @imagejpeg($ni, $dstFile, $quality);
		if (PHP_VERSION_ID < 80500) {
			@imagedestroy($im);
			@imagedestroy($ni);
		}
		return (bool)$ok;
	}
}

if ( ! function_exists('base64EncodeImage')){
	function base64EncodeImage($image_file) {
		if (!is_string($image_file) || !is_file($image_file)) {
			return '';
		}
		$image_info = @getimagesize($image_file);
		if (!is_array($image_info) || empty($image_info['mime'])) {
			return '';
		}
		$image_data = @file_get_contents($image_file);
		if (!is_string($image_data) || $image_data === '') {
			return '';
		}
		return 'data:' . $image_info['mime'] . ';base64,' . chunk_split(base64_encode($image_data));
	}
}

/**
 * 居中裁剪图片
 * @param string $source [原图路径]
 * @param int $width [设置宽度]
 * @param int $height [设置高度]
 * @param string $target [目标路径]
 * @return bool [裁剪结果]
 */
if ( ! function_exists('image_center_crop')){
	function image_center_crop($source, $width, $height, $target)
	{
		if (!is_string($source) || !is_file($source) || !is_string($target) || $target === '') return false;
		$target_w = (int)$width;
		$target_h = (int)$height;
		if ($target_w <= 0 || $target_h <= 0) return false;

		$image = false;
		switch (exif_imagetype($source)) {
			case IMAGETYPE_JPEG:
				$image = @imagecreatefromjpeg($source);
				break;
			case IMAGETYPE_PNG:
				$image = @imagecreatefrompng($source);
				break;
			case IMAGETYPE_GIF:
				$image = @imagecreatefromgif($source);
				break;
		}
		if ($image === false) return false;

		$source_w = imagesx($image);
		$source_h = imagesy($image);
		if ($source_w <= 0 || $source_h <= 0) {
			if (PHP_VERSION_ID < 80500) {
				@imagedestroy($image);
			}
			return false;
		}

		$judge = (($source_w / $source_h) > ($target_w / $target_h));
		$resize_w = (int)round($judge ? ($source_w * $target_h) / $source_h : $target_w);
		$resize_h = (int)round($judge ? $target_h : ($source_h * $target_w) / $source_w);
		$resize_w = max(1, $resize_w);
		$resize_h = max(1, $resize_h);
		$start_x = (int)round($judge ? ($resize_w - $target_w) / 2 : 0);
		$start_y = (int)round(!$judge ? ($resize_h - $target_h) / 2 : 0);

		$resize_img = @imagecreatetruecolor($resize_w, $resize_h);
		$target_img = @imagecreatetruecolor($target_w, $target_h);
		if ($resize_img === false || $target_img === false) {
			if (PHP_VERSION_ID < 80500) {
				if ($resize_img !== false) @imagedestroy($resize_img);
				if ($target_img !== false) @imagedestroy($target_img);
				@imagedestroy($image);
			}
			return false;
		}

		imagecopyresampled($resize_img, $image, 0, 0, 0, 0, $resize_w, $resize_h, $source_w, $source_h);
		imagecopy($target_img, $resize_img, 0, 0, $start_x, $start_y, $resize_w, $resize_h);

		if (!file_exists(dirname($target))) {
			@mkdir(dirname($target), 0755, true);
		}
		$type = exif_imagetype($source);
		if ($type === IMAGETYPE_JPEG) {
			$saved = @imagejpeg($target_img, $target);
		} elseif ($type === IMAGETYPE_PNG) {
			$saved = @imagepng($target_img, $target);
		} else {
			$saved = @imagegif($target_img, $target);
		}

		if (PHP_VERSION_ID < 80500) {
			@imagedestroy($resize_img);
			@imagedestroy($target_img);
			@imagedestroy($image);
		}
		return (bool)$saved && is_file($target);
	}
}
