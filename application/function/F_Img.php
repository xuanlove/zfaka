<?php
/**
 * File: F_Img.php
 * Author: 资料空白
 * Date: 2016-11-11再整理
 */

if (!function_exists('imageDestroyCompat')) {
	function imageDestroyCompat($img) {
		// imagedestroy() 在 PHP 8.5 起弃用，且 PHP 8.0 起 GdImage 自动释放
		if ($img !== false && $img !== null && PHP_VERSION_ID < 80500) {
			\imagedestroy($img);
		}
	}
}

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
		if (!is_string($source) || !is_file($source)) {
			return 'Source image not found !';
		}
		$originalSize = @getimagesize($source);
		if (!is_array($originalSize) || (int)$originalSize[0] < 1 || (int)$originalSize[1] < 1) {
			return 'Invalid source image !';
		}
		$targetWidth = (int)$targetWidth;
		$targetHeight = (int)$targetHeight;
		if ($targetWidth < 1 || $targetHeight < 1) {
			return 'Invalid target size !';
		}

		$targetSize = setWidthHeight((int)$originalSize[0], (int)$originalSize[1], $targetWidth, $targetHeight);
		$targetW = max(1, (int)$targetSize[0]);
		$targetH = max(1, (int)$targetSize[1]);

		$ext = strtolower(getExtension($source));
		if($ext == 'gif'){
			$src = @imagecreatefromgif($source);
		}elseif($ext == 'png'){
			$src = @imagecreatefrompng($source);
		}elseif ($ext == 'jpg' || $ext == 'jpeg'){
			$src = @imagecreatefromjpeg($source);
		}else{
			return 'Unknow image type !';
		}
		if ($src === false) {
			return 'Fail to load source image !';
		}

		$dst = @imagecreatetruecolor($targetW, $targetH);
		if ($dst === false) {
			imageDestroyCompat($src);
			return 'Fail to create thumb !';
		}
		imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, (int)$originalSize[0], (int)$originalSize[1]);

		if(!file_exists($destination)){
			if(!createRDir($destination)){
				imageDestroyCompat($dst);
				imageDestroyCompat($src);
				return 'Unabled to create destination folder !';
			}
		}

		$saveName = basename((string)$saveName);
		if ($saveName === '') {
			imageDestroyCompat($dst);
			imageDestroyCompat($src);
			return 'Fail to create thumb !';
		}
		$thumbName = rtrim($destination, '/\\') . '/' . $saveName . '.' . $ext;

		if($ext == 'gif'){
			$saved = imagegif($dst, $thumbName);
		}else if($ext == 'png'){
			$saved = imagepng($dst, $thumbName);
		}else{
			$saved = imagejpeg($dst, $thumbName, 100);
		}

		imageDestroyCompat($dst);
		imageDestroyCompat($src);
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
		if ($width < 1 || $height < 1) {
			return array(max(1, $maxWidth), max(1, $maxHeight));
		}
		if ($maxWidth < 1 || $maxHeight < 1) {
			return array(max(1, $width), max(1, $height));
		}
		$scale = min($maxWidth / $width, $maxHeight / $height, 1);
		return array(max(1, (int)round($width * $scale)), max(1, (int)round($height * $scale)));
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
		if (!is_string($source) || !is_string($watermarkPath) || !is_file($source) || !is_file($watermarkPath)) {
			return false;
		}
		$oInfo = @getimagesize($source);
		$wInfo = @getimagesize($watermarkPath);
		if (!is_array($oInfo) || !is_array($wInfo) || $oInfo[0] < 1 || $oInfo[1] < 1 || $wInfo[0] < 1 || $wInfo[1] < 1) {
			return false;
		}
		$width = $height = 300;
		$im = @imagecreatetruecolor($width, $height);
		if ($im === false) {
			return false;
		}
		$img_src = @imagecreatefromjpeg($source);
		$watermark = @imagecreatefrompng($watermarkPath);
		if ($img_src === false || $watermark === false) {
			if ($img_src !== false) imageDestroyCompat($img_src);
			if ($watermark !== false) imageDestroyCompat($watermark);
			imageDestroyCompat($im);
			return false;
		}
		imagecopyresampled($im, $img_src, 0, 0, 0, 0, $width, $height, (int)$oInfo[0], (int)$oInfo[1]);
		$pos_x = $width - (int)$wInfo[0];
		$pos_y = $height - (int)$wInfo[1];
		imagecopy($im, $watermark, $pos_x, $pos_y, 0, 0, (int)$wInfo[0], (int)$wInfo[1]);
		$result = imagejpeg($im, $destination, 100);
		imageDestroyCompat($img_src);
		imageDestroyCompat($watermark);
		imageDestroyCompat($im);
		return (bool)$result;
	}
}

if ( ! function_exists('ImageToJPG')){
	function ImageToJPG($srcFile,$dstFile,$towidth,$toheight)
	{
		if (!is_string($srcFile) || !is_file($srcFile)) {
			return false;
		}
		$towidth = (int)$towidth;
		$toheight = (int)$toheight;
		if ($towidth < 1 || $toheight < 1) {
			return false;
		}
		$data = @getimagesize($srcFile);
		if (!is_array($data) || !isset($data[2])) {
			return false;
		}
		$im = false;
		switch ((int)$data[2])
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
			case IMAGETYPE_BMP:
				if (function_exists('imagecreatefrombmp')) {
					$im = @imagecreatefrombmp($srcFile);
				}
				break;
		}
		if ($im === false) {
			return false;
		}

		$srcW = (int)imagesx($im);
		$srcH = (int)imagesy($im);
		if ($srcW < 1 || $srcH < 1) {
			imageDestroyCompat($im);
			return false;
		}
		$dstX = $towidth;
		$dstY = $toheight;
		$ni = @imagecreatetruecolor($dstX, $dstY);
		if ($ni === false) {
			imageDestroyCompat($im);
			return false;
		}
		imagecopyresampled($ni, $im, 0, 0, 0, 0, $dstX, $dstY, $srcW, $srcH);
		$result = imagejpeg($ni, $dstFile, 80);
		imageDestroyCompat($im);
		imageDestroyCompat($ni);
		return (bool)$result;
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
		$size = (int)@filesize($image_file);
		if ($size <= 0) {
			return '';
		}
		$fp = @fopen($image_file, 'rb');
		if ($fp === false) {
			return '';
		}
		$image_data = fread($fp, $size);
		fclose($fp);
		if (!is_string($image_data)) {
			return '';
		}
		return 'data:' . $image_info['mime'] . ';base64,' . base64_encode($image_data);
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
		if (!is_string($source) || !is_file($source)) return false;
		$target_w = (int)$width;
		$target_h = (int)$height;
		if ($target_w < 1 || $target_h < 1) return false;

		$imageInfo = @getimagesize($source);
		if (!is_array($imageInfo) || !isset($imageInfo[2]) || (int)$imageInfo[0] < 1 || (int)$imageInfo[1] < 1) {
			return false;
		}
		$type = (int)$imageInfo[2];
		$image = false;
		switch ($type) {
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

		$source_w = (int)imagesx($image);
		$source_h = (int)imagesy($image);
		if ($source_w < 1 || $source_h < 1) {
			imageDestroyCompat($image);
			return false;
		}
		$judge = (($source_w / $source_h) > ($target_w / $target_h));
		$resize_w = $judge ? (int)round(($source_w * $target_h) / $source_h) : $target_w;
		$resize_h = !$judge ? (int)round(($source_h * $target_w) / $source_w) : $target_h;
		$resize_w = max(1, $resize_w);
		$resize_h = max(1, $resize_h);
		$start_x = $judge ? (int)round(($resize_w - $target_w) / 2) : 0;
		$start_y = !$judge ? (int)round(($resize_h - $target_h) / 2) : 0;
		$start_x = min(max(0, $start_x), max(0, $resize_w - $target_w));
		$start_y = min(max(0, $start_y), max(0, $resize_h - $target_h));

		$resize_img = @imagecreatetruecolor($resize_w, $resize_h);
		$target_img = @imagecreatetruecolor($target_w, $target_h);
		if ($resize_img === false || $target_img === false) {
			if ($resize_img !== false) imageDestroyCompat($resize_img);
			if ($target_img !== false) imageDestroyCompat($target_img);
			imageDestroyCompat($image);
			return false;
		}
		imagecopyresampled($resize_img, $image, 0, 0, 0, 0, $resize_w, $resize_h, $source_w, $source_h);
		imagecopy($target_img, $resize_img, 0, 0, max(0, $start_x), max(0, $start_y), $target_w, $target_h);

		$targetDir = dirname($target);
		if (!is_dir($targetDir)) {
			@mkdir($targetDir, 0755, true);
		}
		$saved = false;
		switch ($type) {
			case IMAGETYPE_JPEG:
				$saved = imagejpeg($target_img, $target);
				break;
			case IMAGETYPE_PNG:
				$saved = imagepng($target_img, $target);
				break;
			case IMAGETYPE_GIF:
				$saved = imagegif($target_img, $target);
				break;
		}
		imageDestroyCompat($resize_img);
		imageDestroyCompat($target_img);
		imageDestroyCompat($image);
		return (bool)$saved && file_exists($target);
	}
}
