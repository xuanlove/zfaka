<?php
// change admin dir , by yumusb. (CLI only)
$sapi_type = php_sapi_name();
if (substr($sapi_type, 0, 3) !== 'cli') {
    exit("You must run it with cli.\n");
}

$baseDir = __DIR__;
$modulesDir = $baseDir.'/application/modules';
$iniFile = $baseDir.'/conf/application.ini';
$initFile = $baseDir.'/application/init.php';

$flag = 0;
$path = '';
$applicationini = is_readable($iniFile) ? file_get_contents($iniFile) : false;
$init = is_readable($initFile) ? file_get_contents($initFile) : false;

if (is_dir($modulesDir) && is_array($entries = scandir($modulesDir))) {
    foreach ($entries as $p) {
        if ($p === '.' || $p === '..') {
            continue;
        }
        if (is_file($modulesDir.'/'.$p.'/controllers/Payment.php')) {
            $path = $p;
            $flag = 1;
            break;
        }
    }
}

$atomicWrite = function ($file, $content) {
    $tmp = tempnam(dirname($file), '.aw_');
    if ($tmp === false) {
        return false;
    }
    $mode = file_exists($file) ? (fileperms($file) & 0777) : 0644;
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, $mode);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
};

if ($flag == 1 && is_string($applicationini) && is_string($init)) {
    echo "[+]Your current admin dir is [".$path."]".PHP_EOL;
    if (count($argv) < 2) {
        echo "[-]Usage: php ".basename(__FILE__)." Yourdir  (format: /^[A-Z][a-zA-Z0-9]{4,15}$/, reserved names disallowed)".PHP_EOL;
        exit(1);
    }
    $todir = trim($argv[1]);
    if (!preg_match('/^[A-Z][a-zA-Z0-9]{4,15}$/', $todir)) {
        echo "[-]Your dir format is wrong. Please match /^[A-Z][a-zA-Z0-9]{4,15}$/".PHP_EOL;
        exit(1);
    }

    $reserved = array('admin', 'index', 'member', 'product', 'crontab', 'install');
    if (in_array(strtolower($todir), $reserved, true)) {
        echo "[-]Target dir cannot be a reserved module name (Index,Member,Product,Crontab,Install,Admin).".PHP_EOL;
        exit(1);
    }
    foreach (scandir($modulesDir) as $entry) {
        if ($entry === '.' || $entry === '..' || $entry === $path) {
            continue;
        }
        if (strcasecmp($entry, $todir) === 0) {
            echo "[-]Target dir conflicts with existing module directory [".$entry."]".PHP_EOL;
            exit(1);
        }
    }
    if (file_exists($modulesDir.'/'.$todir)) {
        echo "[-]Target directory already exists: ".$modulesDir.'/'.$todir.PHP_EOL;
        exit(1);
    }

    if (!is_writable($modulesDir) || !is_writable($iniFile) || !is_writable(dirname($iniFile)) || !is_writable($initFile) || !is_writable(dirname($initFile))) {
        echo "[-]Permission denied: application/modules, conf/application.ini or application/init.php is not writable.".PHP_EOL;
        exit(1);
    }

    // Preserve other module entries in application.modules and only replace current admin module name
    $moduleList = array('Index', 'Member', 'Product', $todir, 'Crontab', 'Install');
    if (preg_match('/^[ \t]*application\.modules[ \t]*=[ \t]*(.+)$/mi', $applicationini, $mm)) {
        $rawModules = trim(trim($mm[1]), "\"' \t");
        $moduleList = array_values(array_filter(array_map('trim', explode(',', $rawModules)), 'strlen'));
    }
    $replacedModule = false;
    foreach ($moduleList as $k => $modName) {
        if (strcasecmp($modName, $path) === 0) {
            $moduleList[$k] = $todir;
            $replacedModule = true;
        }
    }
    if (!$replacedModule) {
        foreach ($moduleList as $k => $modName) {
            if (strcasecmp($modName, 'Admin') === 0) {
                $moduleList[$k] = $todir;
                $replacedModule = true;
            }
        }
    }
    if (!in_array($todir, $moduleList, true)) {
        $moduleList[] = $todir;
    }
    $moduleLine = 'application.modules = "'.implode(',', $moduleList).'"';
    $newIni = preg_replace_callback('/^[ \t]*application\.modules[ \t]*=.*$/mi', function () use ($moduleLine) {
        return $moduleLine;
    }, $applicationini, 1, $iniCount);

    $newInit = preg_replace_callback("/define\(\s*'ADMIN_DIR'\s*,\s*'[^']*'\s*\)/", function () use ($todir) {
        return "define('ADMIN_DIR', '".$todir."')";
    }, $init, 1, $initCount);

    if ($iniCount < 1 || $initCount !== 1 || !is_string($newIni) || !is_string($newInit)) {
        echo "[-]Failed to locate application.modules or ADMIN_DIR definition in config files.".PHP_EOL;
        exit(1);
    }

    echo "[+]We will change [".$path."] to [".$todir."]".PHP_EOL;
    if (!@rename($modulesDir.'/'.$path, $modulesDir.'/'.$todir)) {
        echo "[-]Change [".$path."] to [".$todir."] is Failed (directory rename failed)!!".PHP_EOL;
        exit(1);
    }
    if (!$atomicWrite($iniFile, $newIni) || !$atomicWrite($initFile, $newInit)) {
        echo "[-]Failed writing config files, rolling back...".PHP_EOL;
        $atomicWrite($iniFile, $applicationini);
        $atomicWrite($initFile, $init);
        @rename($modulesDir.'/'.$todir, $modulesDir.'/'.$path);
        exit(1);
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($iniFile, true);
        @opcache_invalidate($initFile, true);
    }
    echo "[+]Change [".$path."] to [".$todir."] is Success!!".PHP_EOL;
    exit(0);
} else {
    echo "[-] Can't get your admin dir or read config files.".PHP_EOL;
    exit(1);
}
