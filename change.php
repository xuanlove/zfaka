<?php
// change admin dir , by yumusb.
$sapi_type = php_sapi_name();
if (substr($sapi_type, 0, 3) !== 'cli') {
    exit("You must run it with cli.");
}

$baseDir = __DIR__;
$modulesDir = $baseDir . '/application/modules';
$iniFile = $baseDir . '/conf/application.ini';
$initFile = $baseDir . '/application/init.php';

$flag = 0;
$path = '';
foreach (glob($modulesDir . '/*', GLOB_ONLYDIR) as $dir) {
    $p = basename($dir);
    if (in_array(strtolower($p), array('index', 'member', 'product', 'crontab', 'install'), true)) {
        continue;
    }
    if (is_file($dir . '/controllers/Payment.php')) {
        $path = $p;
        $flag = 1;
        break;
    }
}

if ($flag == 1 && $path !== '') {
    echo "[+]Your current admin dir is [$path]" . PHP_EOL;
    if (count($argv) < 2) {
        echo "[-]Usage: php change.php Yourdir" . PHP_EOL;
        exit(1);
    }
    $todir = trim($argv[1]);
    if (!preg_match('/^[A-Z][a-zA-Z0-9]{4,15}$/', $todir)) {
        echo "[-]Your dir format is wrong. Please use [A-Z][a-zA-Z0-9]{4,15} (大写字母开头，后接4-15位字母或数字)" . PHP_EOL;
        exit(1);
    }
    if (in_array(strtolower($todir), array('admin', 'index', 'member', 'product', 'crontab', 'install'), true)) {
        echo "[-]Your dir can not be a reserved module name (Admin/Index/Member/Product/Crontab/Install)." . PHP_EOL;
        exit(1);
    }
    if ($path !== $todir && file_exists($modulesDir . '/' . $todir)) {
        echo "[-]Target directory [$todir] already exists." . PHP_EOL;
        exit(1);
    }
    if (!is_file($iniFile) || !is_readable($iniFile) || !is_writable($iniFile) || !is_writable(dirname($iniFile))) {
        echo "[-]Can not read/write conf/application.ini (check directory write permission too)." . PHP_EOL;
        exit(1);
    }
    if (!is_file($initFile) || !is_readable($initFile) || !is_writable($initFile) || !is_writable(dirname($initFile))) {
        echo "[-]Can not read/write application/init.php (check directory write permission too)." . PHP_EOL;
        exit(1);
    }
    if (!is_writable($modulesDir)) {
        echo "[-]Directory application/modules is not writable." . PHP_EOL;
        exit(1);
    }

    $applicationini = file_get_contents($iniFile);
    $init = file_get_contents($initFile);
    if (!is_string($applicationini) || !is_string($init)) {
        echo "[-]Failed to read config files." . PHP_EOL;
        exit(1);
    }

    $applicationiniNew = preg_replace_callback(
        '/^\s*application\.modules\s*=\s*[^\r\n]*$/mi',
        function ($m) use ($path, $todir) {
            $line = $m[0];
            $list = $line;
            if (preg_match('/^\s*application\.modules\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^;\r\n]*))/i', $line, $mm)) {
                $list = ($mm[1] !== '') ? $mm[1] : (($mm[2] !== '') ? $mm[2] : (isset($mm[3]) ? $mm[3] : ''));
            }
            $mods = array();
            foreach (explode(',', $list) as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                if (strcasecmp($part, $path) === 0 || strcasecmp($part, 'Admin') === 0 || strcasecmp($part, $todir) === 0) {
                    $part = $todir;
                }
                if (!in_array($part, $mods, true)) {
                    $mods[] = $part;
                }
            }
            if (!in_array($todir, $mods, true)) {
                array_splice($mods, max(0, count($mods) - 2), 0, array($todir));
            }
            return 'application.modules = "' . implode(',', $mods) . '"';
        },
        $applicationini,
        1,
        $modCount
    );
    $initNew = preg_replace(
        "/define\(\s*['\"]ADMIN_DIR['\"]\s*,\s*['\"][^'\"]*['\"]\s*\)\s*;/i",
        "define('ADMIN_DIR', '" . $todir . "');",
        $init,
        1,
        $initCount
    );
    if ($modCount !== 1 || !is_string($applicationiniNew) || $initCount !== 1 || !is_string($initNew)) {
        echo "[-]Failed to prepare new config content (application.modules or ADMIN_DIR not found)." . PHP_EOL;
        exit(1);
    }

    echo "[+]We will change [$path] to [$todir]" . PHP_EOL;
    $renamed = false;
    if ($path !== $todir) {
        if (!@rename($modulesDir . '/' . $path, $modulesDir . '/' . $todir)) {
            echo "[-]Change [$path] to [$todir] is Failed (rename failed)!!" . PHP_EOL;
            exit(1);
        }
        $renamed = true;
    }

    $iniOk = atomic_write_file($iniFile, $applicationiniNew);
    $initOk = $iniOk ? atomic_write_file($initFile, $initNew) : false;
    if (!$iniOk || !$initOk) {
        atomic_write_file($iniFile, $applicationini);
        atomic_write_file($initFile, $init);
        if ($renamed) {
            @rename($modulesDir . '/' . $todir, $modulesDir . '/' . $path);
        }
        echo "[-]Write config failed, rolled back directory and config files!!" . PHP_EOL;
        exit(1);
    }

    echo "[+]Change [$path] to [$todir] is Success!!" . PHP_EOL;
    echo "[!]If you use PHP-FPM with opcache/yaf config cache, please reload PHP-FPM to apply changes." . PHP_EOL;
} else {
    echo "[-] Can't get your admin dir." . PHP_EOL;
    exit(1);
}

function atomic_write_file($file, $content)
{
    $dir = dirname($file);
    $tmp = $dir . '/.zfa_change_' . bin2hex(random_bytes(6)) . '.tmp';
    $written = @file_put_contents($tmp, $content, LOCK_EX);
    if ($written === false || $written !== strlen($content)) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}
