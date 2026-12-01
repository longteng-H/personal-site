<?php

$dataDir = \TypechoPlugin\HomepageAdmin\Plugin::dataDir();
$configFile = $dataDir . '/config/config.json';
$sitesDir = $dataDir . '/sites';
$currentUrl = $request->getRequestUrl();
$formToken = $security->getToken($currentUrl);

// 读取现有左侧站点列表
$sidebarSites = [];
if (is_dir($sitesDir)) {
    foreach (glob($sitesDir . '/*', GLOB_ONLYDIR) as $dir) {
        $infoFile = $dir . '/info.json';
        if (file_exists($infoFile)) {
            $info = json_decode(file_get_contents($infoFile), true);
            if ($info && isset($info['name'], $info['url'])) {
                $sidebarSites[] = [
                    'slug' => basename($dir),
                    'name' => $info['name'],
                    'url'  => $info['url'],
                ];
            }
        }
    }
}

// 读取现有相册列表
$galleryDir = $dataDir . '/gallery';
$albums = [];

// 技能数据目录
$skillsDir = $dataDir . '/skills';
$skillsFile = $skillsDir . '/skills.json';
$iconsDir = $skillsDir . '/icons';

/**
 * 扫描 html/tools/<slug>/，返回每个工具的元数据与入口探测结果。
 * 规则刻意与前端接口 api/get-tools.php 保持一致，否则「后台看到的」和「前台看到的」会对不上。
 */
if (!function_exists('hp_scan_tools')) {
    function hp_scan_tools($root)
    {
        $out = [];
        if (!is_dir($root)) return $out;
        foreach ((array)glob($root . '/*', GLOB_ONLYDIR) as $dir) {
            $slug = basename($dir);
            // 下划线 / 点开头的目录是内部资源，不参与扫描（同 get-tools.php）
            if ($slug === '' || $slug[0] === '_' || $slug[0] === '.') continue;
            // 允许大写：上传 zip 解出来的目录常是 pdfTools 这种驼峰名，不能因为大小写就看不见
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,31}$/', $slug)) continue;

            $infoFile = $dir . '/info.json';
            $meta = [];
            if (is_file($infoFile)) {
                $decoded = json_decode((string)@file_get_contents($infoFile), true);
                if (is_array($decoded)) $meta = $decoded;
            }

            // 入口优先级：info.json 的 entry > index.html/htm > 目录内唯一的 html > 常见命名
            $entry = '';
            $prefer = isset($meta['entry']) ? (string)$meta['entry'] : '';
            if ($prefer !== '' && strpos($prefer, '..') === false && is_file($dir . '/' . $prefer)) {
                $entry = $prefer;
            }
            if ($entry === '') {
                foreach (['index.html', 'index.htm'] as $c) {
                    if (is_file($dir . '/' . $c)) { $entry = $c; break; }
                }
            }
            if ($entry === '') {
                $htmls = [];
                foreach ((array)scandir($dir) as $f) {
                    if ($f === '.' || $f === '..') continue;
                    if (!is_file($dir . '/' . $f)) continue;
                    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                    if ($ext === 'html' || $ext === 'htm') $htmls[] = $f;
                }
                if (count($htmls) === 1) {
                    $entry = $htmls[0];
                } elseif (count($htmls) > 1) {
                    foreach ($htmls as $f) {
                        $base = strtolower(pathinfo($f, PATHINFO_FILENAME));
                        if (in_array($base, ['index', 'main', 'home', 'default'], true)) { $entry = $f; break; }
                    }
                }
            }

            $out[] = [
                'slug'   => $slug,
                'dir'    => $dir,
                'meta'   => $meta,
                'entry'  => $entry,
                'name'   => isset($meta['name']) ? (string)$meta['name'] : '',
                'desc'   => isset($meta['desc']) ? (string)$meta['desc'] : '',
                'cat'    => isset($meta['cat']) ? (string)$meta['cat'] : '',
                'tags'   => (isset($meta['tags']) && is_array($meta['tags'])) ? $meta['tags'] : [],
                'order'  => isset($meta['order']) ? (int)$meta['order'] : 999,
                'hidden' => !empty($meta['hidden']),
            ];
        }
        usort($out, function ($a, $b) {
            if ($a['order'] === $b['order']) return strcmp($a['slug'], $b['slug']);
            return $a['order'] - $b['order'];
        });
        return $out;
    }
}

/**
 * 工具包上传（zip）用的辅助函数。
 * 目录名规则必须与 hp_scan_tools / api/get-tools.php 保持一致：首字符字母数字，其余字母数字下划线连字符，最长 32。
 */
if (!function_exists('hp_norm_tool_dir')) {
    /** 把用户输入 / 压缩包名洗成合法目录名；洗不出来返回空串 */
    function hp_norm_tool_dir($s)
    {
        $s = str_replace('\\', '/', (string)$s);
        $s = basename($s);                                    // 去掉任何路径成分
        $s = preg_replace('/[^A-Za-z0-9_-]+/u', '-', $s);      // 空格、点、中文一律变连字符
        $s = trim($s, '-_');
        if ($s === '') return '';
        if (strlen($s) > 32) $s = substr($s, 0, 32);
        if (!preg_match('/^[A-Za-z0-9]/', $s)) $s = 'tool-' . $s;
        return $s;
    }
}

if (!function_exists('hp_rmdir')) {
    /** 递归删目录：只用于临时目录和已被备份过的旧工具目录 */
    function hp_rmdir($dir)
    {
        if (!is_dir($dir)) return true;
        foreach ((array)scandir($dir) as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = $dir . DIRECTORY_SEPARATOR . $f;
            if (is_dir($p) && !is_link($p)) hp_rmdir($p); else @unlink($p);
        }
        return @rmdir($dir);
    }
}

if (!function_exists('hp_copy_dir')) {
    /** 递归复制目录，返回复制的文件数。用 copy 不用 rename：临时目录和 tools 常不在同一个盘 */
    function hp_copy_dir($src, $dst)
    {
        if (!is_dir($src)) return 0;
        if (!is_dir($dst) && !@mkdir($dst, 0755, true)) return 0;
        $n = 0;
        foreach ((array)scandir($src) as $f) {
            if ($f === '.' || $f === '..') continue;
            $a = $src . DIRECTORY_SEPARATOR . $f;
            $b = $dst . DIRECTORY_SEPARATOR . $f;
            if (is_dir($a)) { $n += hp_copy_dir($a, $b); }
            elseif (@copy($a, $b)) { $n++; }
        }
        return $n;
    }
}

if (!function_exists('hp_fix_name')) {
    /** Windows 资源管理器压的 zip，中文文件名是 GBK 字节；不是合法 UTF-8 就转一下，免得落盘变乱码 */
    function hp_fix_name($s)
    {
        $s = (string)$s;
        if ($s === '') return $s;
        if (preg_match('//u', $s)) return $s;   // 已经是合法 UTF-8
        foreach (['GBK', 'GB18030', 'BIG5'] as $enc) {
            $t = @iconv($enc, 'UTF-8//IGNORE', $s);
            if ($t !== false && $t !== '' && preg_match('//u', $t)) return $t;
        }
        return $s;
    }
}

if (!function_exists('hp_pick_entry')) {
    /** 在目录里挑入口文件，规则与 api/get-tools.php 的 pick_entry 一致 */
    function hp_pick_entry($dir)
    {
        foreach (['index.html', 'index.htm'] as $c) {
            if (is_file($dir . '/' . $c)) return $c;
        }
        $htmls = [];
        foreach ((array)scandir($dir) as $f) {
            if ($f === '.' || $f === '..' || !is_file($dir . '/' . $f)) continue;
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            if ($ext === 'html' || $ext === 'htm') $htmls[] = $f;
        }
        if (count($htmls) === 1) return $htmls[0];
        foreach ($htmls as $f) {
            $base = strtolower(pathinfo($f, PATHINFO_FILENAME));
            if (in_array($base, ['index', 'main', 'home', 'default'], true)) return $f;
        }
        return '';
    }
}

/**
 * 读 zip 的两种实现：优先 ZipArchive（php-zip），没有就退回 PharData（PHP 自带，只要装了 phar + zlib）。
 * 很多空间默认不开 php-zip，只判 ZipArchive 会让功能直接不可用，所以这里兜一层。
 */
if (!function_exists('hp_zip_handle')) {
    /** 打开并缓存 zip 句柄（同一路径只开一次，3000 个文件逐个重开会很慢） */
    function hp_zip_handle($path)
    {
        static $handles = [];
        $key = md5($path);
        if (array_key_exists($key, $handles)) return $handles[$key];

        $h = null;
        if (class_exists('ZipArchive')) {
            $z = new ZipArchive();
            if ($z->open($path) === true) $h = $z;
        }
        if ($h === null && class_exists('PharData')) {
            try { $h = new PharData($path); }
            catch (Exception $e) { $h = null; }
            catch (Throwable $e) { $h = null; }
        }
        $handles[$key] = $h;
        return $h;
    }
}

if (!function_exists('hp_zip_relname')) {
    /** 把 phar://F:/x/pkg.zip/a/b.html 变成 a/b.html */
    function hp_zip_relname($zipPath, $full)
    {
        $full = str_replace('\\', '/', (string)$full);
        $prefix = 'phar://' . str_replace('\\', '/', $zipPath) . '/';
        if (strpos($full, $prefix) === 0) return substr($full, strlen($prefix));
        if (preg_match('#^phar://.*?\.zip/(.*)$#is', $full, $m)) return $m[1];
        return $full;
    }
}

if (!function_exists('hp_zip_entries')) {
    /** 列出条目 [['name'=>相对路径, 'size'=>字节], ...]；打不开返回 false */
    function hp_zip_entries($path)
    {
        $h = hp_zip_handle($path);
        if (!$h) return false;

        $out = [];
        if ($h instanceof ZipArchive) {
            for ($i = 0; $i < $h->numFiles; $i++) {
                $s = $h->statIndex($i);
                if (!$s) continue;
                $out[] = ['name' => (string)$s['name'], 'size' => (int)$s['size']];
            }
            return $out;
        }

        try {
            $it = new RecursiveIteratorIterator($h, RecursiveIteratorIterator::SELF_FIRST);
            foreach ($it as $f) {
                if ($f->isDir()) continue;
                $out[] = ['name' => hp_zip_relname($path, $f->getPathname()), 'size' => (int)$f->getSize()];
            }
        } catch (Exception $e) { return false; }
        catch (Throwable $e) { return false; }
        return $out;
    }
}

if (!function_exists('hp_zip_read')) {
    /** 读单个条目内容；失败返回 false */
    function hp_zip_read($path, $name)
    {
        $h = hp_zip_handle($path);
        if (!$h) return false;

        if ($h instanceof ZipArchive) {
            return $h->getFromName($name);
        }
        try {
            $node = $h[$name];
            return $node->getContent();
        } catch (Exception $e) { return false; }
        catch (Throwable $e) { return false; }
    }
}

// 工具箱目录（前端 html/tools/，与 data/ 同级）
$toolsRoot = dirname($dataDir) . '/tools';
$toolList = hp_scan_tools($toolsRoot);

/* 动态壁纸资源目录（网站根目录 html/wallpapers/）。
   和 tools/ 一样是「丢文件进去就出现」，只是这里只认视频和 HTML 页面。
   引擎按 ./wallpapers/文件名 取，所以配置里只存文件名，不存路径。 */
$wallpapersRoot = dirname($dataDir) . '/wallpapers';
$wpAllowExt = ['mp4' => 'video', 'webm' => 'video', 'ogv' => 'video', 'ogg' => 'video',
               'm4v' => 'video', 'html' => 'html', 'htm' => 'html'];
$wallpaperFiles = [];
if (is_dir($wallpapersRoot)) {
    foreach (scandir($wallpapersRoot) as $wf) {
        if ($wf === '.' || $wf === '..') continue;
        $wfp = $wallpapersRoot . '/' . $wf;
        if (!is_file($wfp)) continue;
        $wext = strtolower(pathinfo($wf, PATHINFO_EXTENSION));
        if (!isset($wpAllowExt[$wext])) continue;
        $wallpaperFiles[] = [
            'name' => $wf,
            'size' => filesize($wfp),
            'type' => $wpAllowExt[$wext],
        ];
    }
    usort($wallpaperFiles, function ($a, $b) { return strcmp($a['name'], $b['name']); });
}

/* 工具箱「手动条目」（应急用）。单独存一个文件，不塞进 config.json：
   保存设置时 $config 是由 $fields 逐项重建后整体覆盖写的，放进去会被抹掉。
   正常工具靠目录扫描出现，这里只是目录扫不到时的兜底（工具页在别处、或接口异常想先挂个入口）。 */
$toolsManualFile = $dataDir . '/config/tools-manual.json';
$toolsManual = [];
if (is_file($toolsManualFile)) {
    $decoded = json_decode((string)@file_get_contents($toolsManualFile), true);
    if (is_array($decoded)) {
        $toolsManual = array_values(array_filter($decoded, 'is_array'));
    }
}

if (is_dir($galleryDir)) {
    foreach (glob($galleryDir . '/*', GLOB_ONLYDIR) as $dir) {
        $infoFile = $dir . '/info.json';
        if (file_exists($infoFile)) {
            $info = json_decode(file_get_contents($infoFile), true);
            if ($info && isset($info['name'], $info['date'])) {
                $files = [];
                foreach (['jpg','jpeg','png','webp','gif'] as $ext) {
                    foreach (glob($dir . '/*.' . $ext) as $f) {
                        $files[] = ['name' => basename($f), 'mtime' => filemtime($f)];
                    }
                }
                usort($files, function ($a, $b) { return $a['mtime'] - $b['mtime']; });
                $fileNames = array_map(function ($f) { return $f['name']; }, $files);
                $fileMtimes = array_map(function ($f) { return $f['mtime']; }, $files);
                // 封面 = 最早的一张
                $coverFile = '';
                if (count($fileNames) > 0) {
                    $coverFile = $fileNames[0];
                }
                $albums[] = [
                    'slug'    => basename($dir),
                    'name'    => $info['name'],
                    'date'    => $info['date'],
                    'desc'    => $info['description'] ?? '',
                    'cover'   => $coverFile,
                    'images'  => count($fileNames),
                    'files'   => $fileNames,
                    'mtimes'  => $fileMtimes,
                ];
            }
        }
    }
    usort($albums, function ($a, $b) { return strcmp($b['date'], $a['date']); });
}

if ($request->isPost()) {
    $security->protect();

    /* ── 工具箱：上传 ZIP 工具包 ────────────────────────────────────────
       前端用 XHR 提交（要进度条）。注意必须 POST 到**同一个 URL**：
       $security->protect() 的 token 是按请求 URL 生成的，换了 URL 会校验失败。
       所以用隐藏字段 hp_upload_tool=1 认领，处理完直接输出 JSON 退出，
       不往下走「把整页字段都存一遍」的逻辑。 */
    if ($request->get('hp_upload_tool', '') === '1') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $reply = function ($ok, $msg, $extra = []) {
            echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], (array)$extra),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        };

        if (!class_exists('ZipArchive') && !class_exists('PharData')) {
            $reply(false, '服务器既没有 php-zip 扩展，也没有 Phar，解不了压。请让空间商开一个（首选 php-zip）。');
        }
        if (!is_dir($toolsRoot) && !@mkdir($toolsRoot, 0755, true)) {
            $reply(false, '工具目录 html/tools/ 不存在，也建不出来（检查目录权限）。');
        }

        $f = isset($_FILES['tool_zip']) ? $_FILES['tool_zip'] : null;
        if (!$f || empty($f['tmp_name']) || !is_string($f['tmp_name'])) {
            $reply(false, '没有收到文件。如果文件比较大，多半是超过了服务器 post_max_size 限制。');
        }
        if ((int)$f['error'] !== UPLOAD_ERR_OK) {
            $errMap = [
                UPLOAD_ERR_INI_SIZE   => '文件超过服务器 upload_max_filesize 限制',
                UPLOAD_ERR_FORM_SIZE  => '文件超过表单允许的大小',
                UPLOAD_ERR_PARTIAL    => '上传被中断，请重试',
                UPLOAD_ERR_NO_FILE    => '没有选择文件',
                UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录',
                UPLOAD_ERR_CANT_WRITE => '服务器写临时文件失败',
                UPLOAD_ERR_EXTENSION  => '被 PHP 扩展拦截了',
            ];
            $code = (int)$f['error'];
            $reply(false, (isset($errMap[$code]) ? $errMap[$code] : '上传失败') . '（错误码 ' . $code . '）');
        }

        // 看文件头，别只信扩展名
        $fh = @fopen($f['tmp_name'], 'rb');
        $magic = $fh ? fread($fh, 4) : '';
        if ($fh) fclose($fh);
        if ($magic !== "PK\x03\x04" && $magic !== "PK\x05\x06") {
            $reply(false, '这个文件不是 zip（文件头不对）。请用系统的「发送到 → 压缩(zipped)文件夹」重新打包。');
        }

        $dirInput = trim((string)$request->get('tool_dir', ''));
        $slug = hp_norm_tool_dir($dirInput !== '' ? $dirInput : pathinfo((string)$f['name'], PATHINFO_FILENAME));
        if ($slug === '') {
            $reply(false, '认不出目录名。只能用字母、数字、下划线、连字符（例如 pdfTools），请在「目录名」里手动填一个。');
        }

        /* 先建临时目录。PharData 只认 .zip 后缀，而 PHP 上传出来的临时文件叫 phpXXXX.tmp，
           所以先复制一份 __pkg.zip；解压结果放 files/ 子目录，最后整目录搬走。 */
        try { $rnd = bin2hex(random_bytes(6)); }
        catch (Exception $e) { $rnd = str_replace('.', '', uniqid('', true)); }
        $tmpRoot = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'hp_toolzip_' . $rnd;
        $tmpOut  = $tmpRoot . DIRECTORY_SEPARATOR . 'files';
        if (!@mkdir($tmpOut, 0755, true)) {
            $reply(false, '建不了临时目录（' . sys_get_temp_dir() . '），检查系统临时目录权限。');
        }
        $pkg = $tmpRoot . DIRECTORY_SEPARATOR . '__pkg.zip';
        if (!@copy($f['tmp_name'], $pkg)) {
            hp_rmdir($tmpRoot);
            $reply(false, '读不到上传的临时文件（可能已被服务器清理）。请重试。');
        }

        $entries = hp_zip_entries($pkg);
        if (!is_array($entries)) {
            hp_rmdir($tmpRoot);
            $reply(false, '这个 zip 打不开，文件可能损坏，或者用了不支持的压缩方式（加密、分卷）。');
        }

        // 工具包应该只有静态文件；php/脚本类一律拒绝（nginx 那层禁了 PHP，这里再挡一道）
        $banExt = ['php','php3','php4','php5','php7','phtml','pht','phar','cgi','pl','py','sh','bash',
                   'shtml','jsp','asp','aspx','exe','dll','so','bat','cmd','ps1','htaccess','htpasswd'];
        $banName = ['.htaccess', '.user.ini', 'web.config', '.htpasswd'];
        $maxFiles = 3000;
        $maxBytes = 200 * 1024 * 1024;

        $map = [];        // 待解压条目（相对路径）
        $tops = [];       // 顶层首段 => 1
        $rootFiles = 0;
        $total = 0;

        foreach ($entries as $e) {
            $raw  = (string)$e['name'];   // zip 里的原始名：读内容要用它
            $name = hp_fix_name($raw);    // 落盘用的名字：必要时已从 GBK 转成 UTF-8

            // macOS 打包会塞 __MACOSX/ 和 .DS_Store，直接跳过而不是报错
            if (strpos($name, '__MACOSX/') === 0 || substr($name, -9) === '.DS_Store') continue;
            // 目录条目（以 / 结尾）不用单独处理，写文件时 mkdir 会建出来
            if ($name === '' || substr($name, -1) === '/') continue;

            if (strpos($name, '\\') !== false || strpos($name, '/') === 0 || preg_match('#(^|/)\.\.(/|$)#', $name)) {
                hp_rmdir($tmpRoot);
                $reply(false, '压缩包里有非法路径：' . $name);
            }
            if (preg_match('/[\x00-\x1f]/', $name)) {
                hp_rmdir($tmpRoot);
                $reply(false, '压缩包里有异常文件名（含控制字符）。');
            }

            $base = basename($name);
            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            if (in_array($ext, $banExt, true) || in_array(strtolower($base), $banName, true)) {
                hp_rmdir($tmpRoot);
                $reply(false, '压缩包里有可执行或配置文件：' . $name . '。工具包只该包含 html、css、js、图片这类静态文件。');
            }

            if (count($map) >= $maxFiles) { hp_rmdir($tmpRoot); $reply(false, '压缩包内文件太多（超过 ' . $maxFiles . ' 个）。'); }
            $total += (int)$e['size'];
            if ($total > $maxBytes) { hp_rmdir($tmpRoot); $reply(false, '解压后体积超过 200MB，已拒绝。'); }

            $parts = explode('/', $name);
            if (count($parts) === 1) $rootFiles++;
            $tops[$parts[0]] = 1;
            $map[] = ['key' => $raw, 'rel' => $name];
        }

        if (!$map) { hp_rmdir($tmpRoot); $reply(false, '压缩包里没有可用的文件（空包，或者包内路径异常被跳过了）。'); }

        /* 决定要不要剥掉外层目录：
           根目录直接有文件（index.html + assets/）→ 原样铺开；
           否则必须是「只有一个顶层文件夹」（pdfTools/...）→ 剥掉这一层。 */
        $strip = '';
        if ($rootFiles === 0) {
            if (count($tops) > 1) {
                hp_rmdir($tmpRoot);
                $reply(false, '压缩包顶层有多个文件夹（' . implode('、', array_slice(array_keys($tops), 0, 5)) .
                    '），分不清要装哪个。请只把要安装的那个工具文件夹打包进去。');
            }
            $strip = key($tops) . '/';
        }

        $count = 0;
        foreach ($map as $m) {
            $name = $m['rel'];
            $rel = $strip !== '' ? substr($name, strlen($strip)) : $name;
            if ($rel === false || $rel === '') continue;
            $dest = $tmpOut . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $dd = dirname($dest);
            if (!is_dir($dd)) @mkdir($dd, 0755, true);

            $body = hp_zip_read($pkg, $m['key']);
            if ($body === false) continue;
            if (@file_put_contents($dest, $body) === false) continue;
            $count++;
        }
        if ($count === 0) { hp_rmdir($tmpRoot); $reply(false, '解压过程中没有写出任何文件。'); }

        $target = $toolsRoot . DIRECTORY_SEPARATOR . $slug;
        $existed = is_dir($target);
        if ($existed && $request->get('tool_overwrite', '') !== '1') {
            hp_rmdir($tmpRoot);
            $reply(false, '目录 html/tools/' . $slug . '/ 已经存在。要替换它，请勾上「覆盖同名目录」。', ['exists' => 1, 'slug' => $slug]);
        }

        // 覆盖前先把旧目录挪到 data/tool-backup/，出问题还能拿回来
        $backupRel = '';
        if ($existed) {
            $bkRoot = $dataDir . '/tool-backup';
            if (!is_dir($bkRoot)) @mkdir($bkRoot, 0755, true);
            $bkName = $slug . '-' . date('Ymd-His');
            if (!hp_copy_dir($target, $bkRoot . '/' . $bkName)) {
                hp_rmdir($tmpRoot);
                $reply(false, '旧目录备份失败，为了不丢东西没有执行覆盖。请检查 data/ 目录权限。');
            }
            hp_rmdir($target);
            $backupRel = 'data/tool-backup/' . $bkName;
        }

        if (!hp_copy_dir($tmpOut, $target)) {
            hp_rmdir($tmpRoot);
            $reply(false, '把文件搬到 html/tools/' . $slug . '/ 失败，检查那个目录的写权限。');
        }
        hp_rmdir($tmpRoot);

        $entry = hp_pick_entry($target);
        $reply(true, '已解压到 html/tools/' . $slug . '/', [
            'slug'    => $slug,
            'files'   => $count,
            'entry'   => $entry,
            'url'     => '/tools/' . rawurlencode($slug) . '/' . ($entry !== '' ? rawurlencode($entry) : ''),
            'backup'  => $backupRel,
            'existed' => $existed,
        ]);
    }

    /* ── 动态壁纸：上传 / 删除 ──────────────────────────────────────────
       与工具包同一套路：XHR 提交到当前 URL（token 按 URL 生成），
       用 hp_upload_wallpaper / hp_del_wallpaper 认领，处理完输出 JSON 退出。 */
    if ($request->get('hp_upload_wallpaper', '') === '1' || $request->get('hp_del_wallpaper', '') === '1') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $reply = function ($ok, $msg, $extra = []) {
            echo json_encode(array_merge(['ok' => $ok, 'msg' => $msg], (array)$extra),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        };

        if (!is_dir($wallpapersRoot) && !@mkdir($wallpapersRoot, 0755, true)) {
            $reply(false, '壁纸目录 html/wallpapers/ 不存在，也建不出来（检查目录权限）。');
        }

        /* 只取文件名，且限定字符集：挡掉 ../ 、绝对路径、中文以外的怪字符。
           落盘名和配置里存的都是这个值，前后端只认一套规则。 */
        $clean = function ($raw) {
            $n = basename(str_replace('\\', '/', (string)$raw));
            return preg_match('/^[A-Za-z0-9._-]+$/', $n) ? $n : '';
        };

        if ($request->get('hp_del_wallpaper', '') === '1') {
            $name = $clean($request->get('wp_del_file', ''));
            if ($name === '') $reply(false, '文件名不合法。');
            $p = $wallpapersRoot . '/' . $name;
            if (!is_file($p)) $reply(false, '这个文件已经不在了。');
            if (!@unlink($p)) $reply(false, '删除失败，检查 html/wallpapers/ 的写权限。');
            $reply(true, '已删除：' . $name, ['file' => $name]);
        }

        $f = isset($_FILES['wp_file']) ? $_FILES['wp_file'] : null;
        if (!$f || empty($f['tmp_name']) || !is_string($f['tmp_name'])) {
            $reply(false, '没有收到文件。视频比较大的话，多半是超过了服务器 post_max_size 限制。');
        }
        if ((int)$f['error'] !== UPLOAD_ERR_OK) {
            $errMap = [
                UPLOAD_ERR_INI_SIZE   => '文件超过服务器 upload_max_filesize 限制',
                UPLOAD_ERR_FORM_SIZE  => '文件超过表单允许的大小',
                UPLOAD_ERR_PARTIAL    => '上传被中断，请重试',
                UPLOAD_ERR_NO_FILE    => '没有选择文件',
                UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录',
                UPLOAD_ERR_CANT_WRITE => '服务器写临时文件失败',
                UPLOAD_ERR_EXTENSION  => '被 PHP 扩展拦截了',
            ];
            $code = (int)$f['error'];
            $reply(false, (isset($errMap[$code]) ? $errMap[$code] : '上传失败') . '（错误码 ' . $code . '）');
        }

        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!isset($wpAllowExt[$ext])) {
            $reply(false, '只接受 mp4 / webm / ogv / m4v 视频，或 html / htm 页面。');
        }

        // 文件名转成纯 ASCII，避免中文名在 URL 里被各种环境编码成不同结果
        $base = pathinfo((string)$f['name'], PATHINFO_FILENAME);
        $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', $base);
        $base = trim((string)$base, '-_');
        if ($base === '') $base = 'wallpaper';
        $base = substr($base, 0, 48);

        $name = $base . '.' . $ext;
        $i = 1;
        while (is_file($wallpapersRoot . '/' . $name)) {
            $i++;
            $name = $base . '-' . $i . '.' . $ext;
        }
        if (!@move_uploaded_file($f['tmp_name'], $wallpapersRoot . '/' . $name)) {
            $reply(false, '文件没能写入 html/wallpapers/，检查目录权限。');
        }
        @chmod($wallpapersRoot . '/' . $name, 0644);

        $reply(true, '已上传：' . $name, [
            'file' => $name,
            'type' => $wpAllowExt[$ext],
            'size' => (int)filesize($wallpapersRoot . '/' . $name),
        ]);
    }

    // 删除站点（独立处理，立即返回）
    $deleteSite = $request->get('delete_site', '');
    if ($deleteSite !== '' && preg_match('/^[a-zA-Z0-9\x{4e00}-\x{9fa5}-]+$/u', $deleteSite)) {
        $target = $sitesDir . '/' . $deleteSite;
        if (is_dir($target)) {
            array_map('unlink', glob($target . '/*'));
            @rmdir($target);
        }
        \Widget\Notice::alloc()->set(_t('站点已删除'), 'success');
        $response->goBack();
    }

    $fields = [
        'siteName', 'greeting', 'ownerName', 'title', 'description',
        'intro1', 'intro2', 'homepageLocation', 'homepageRole', 'homepageTags', 'homepageFooter',
        'avatarPath', 'showBilibili', 'showSnake', 'snakeSpeed', 'showQuotes', 'showAvatar', 'showFrame', 'darkModeDefault',
        'quotesFile', 'quotesSpeed', 'bilibiliMid', 'githubCacheTtl',
        'siteBlogName', 'siteBlogDesc', 'siteBlogLink',
        'siteGalleryName', 'siteGalleryDesc', 'siteGalleryLink',
        'siteOpenName', 'siteOpenDesc', 'siteOpenLink',
        'siteWikiName', 'siteWikiDesc', 'siteWikiLink',
        'treasureTitle', 'toolboxTitle', 'toolboxSub',
        'customHeadCode', 'customCss',
        'treasureDecoShow', 'treasureDecoLeft1', 'treasureDecoLeft2', 'treasureDecoLeft3',
        'treasureDecoRight1', 'treasureDecoRight2', 'treasureDecoRight3',
        'bgImage', 'bgBlur', 'bgOverlayOpacity', 'themeColor',
        'bgSize', 'bgPosition', 'bgAttachment', 'itemBgAlpha',
        'wpScrim', 'wpScrimBlur', 'wpScrimOpacity', 'wpScrimScope',
        'wpSource', 'wpCustomType', 'wpCustomFile', 'wpCustomFileDark', 'wpCustomFileLight',
        'themeColorDark', 'bgColorLight', 'bgColorDark',
        'itemBgLight', 'itemBgDark', 'itemHoverLight', 'itemHoverDark',
        'textColorLight', 'textColorDark', 'itemTextLight', 'itemTextDark',
        'footerColorLight', 'footerColorDark', 'sectionTitleLight', 'sectionTitleDark',
        'cardRadius', 'cardShadow', 'contentWidth', 'baseFontSize', 'fontFamily',
        'uiSkin', 'glassOn', 'grainOn', 'motionOn', 'cardBorder', 'accentFollowSkin',
        'uiLayout',
    ];
    $prevConfig = json_decode(@file_get_contents($configFile), true) ?: [];
    $config = [];
    foreach ($fields as $f) {
        $config[$f] = $request->get($f, '');
    }
    /* bgImage 不来自表单控件（只由「上传背景图 / 清除背景图」两个动作决定），
       这里必须继承旧值 —— 否则每点一次保存就会把已上传的背景图清掉。 */
    $config['bgImage'] = $prevConfig['bgImage'] ?? '';
    // 贪吃蛇速度：px/帧，限制 0.6~6，留空或非法值回退 2.4（前端还会再兜一层）
    $snakeSp = (float)$config['snakeSpeed'];
    if (!is_finite($snakeSp) || $snakeSp <= 0) {
        $snakeSp = 2.4;
    }
    $config['snakeSpeed'] = (string)round(max(0.6, min(6.0, $snakeSp)), 2);

    /* 动态壁纸：来源只认 default / custom；文件名只留纯文件名，
       挡掉 ../ 与绝对路径；类型只认 video / html。
       三个文件字段走同一套清洗：暗色专用 / 亮色专用 / 通用。 */
    $config['wpSource'] = ($config['wpSource'] === 'custom') ? 'custom' : 'default';
    $config['wpCustomType'] = ($config['wpCustomType'] === 'html') ? 'html' : 'video';
    foreach (['wpCustomFile', 'wpCustomFileDark', 'wpCustomFileLight'] as $wfk) {
        $config[$wfk] = basename(str_replace('\\', '/', (string)$config[$wfk]));
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $config[$wfk])) {
            $config[$wfk] = '';
        }
    }
    // 选了 custom 却三个文件全空 → 退回 default，避免整块背景消失
    if ($config['wpSource'] === 'custom'
        && $config['wpCustomFile'] === ''
        && $config['wpCustomFileDark'] === ''
        && $config['wpCustomFileLight'] === '') {
        $config['wpSource'] = 'default';
    }
    $config['wpScrimScope'] = ($config['wpScrimScope'] === 'all') ? 'all' : '';
    if (!is_dir(dirname($configFile))) {
        @mkdir(dirname($configFile), 0755, true);
    }

    $token = $request->get('githubToken', '');
    if ($token !== '') {
        $tokenDir = $dataDir . '/github';
        if (!is_dir($tokenDir)) {
            @mkdir($tokenDir, 0755, true);
        }
        file_put_contents($tokenDir . '/token.txt', $token);
    }

    $notesCfgPath = $dataDir . '/notes/config.json';
    $notesCfg = ['active' => 'nice.json', 'speed' => 80];
    if (file_exists($notesCfgPath)) {
        $existing = json_decode(file_get_contents($notesCfgPath), true);
        if (is_array($existing)) {
            $notesCfg = $existing;
        }
    }
    $notesCfg['active'] = $request->get('quotesFile', $notesCfg['active']);
    $notesCfg['speed'] = (int)$request->get('quotesSpeed', $notesCfg['speed']);
    if (!is_dir(dirname($notesCfgPath))) {
        @mkdir(dirname($notesCfgPath), 0755, true);
    }
    file_put_contents($notesCfgPath, json_encode($notesCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

    $newSiteName = trim($request->get('new_site_name', ''));
    $newSiteUrl  = trim($request->get('new_site_url', ''));
    if ($newSiteName !== '' && $newSiteUrl !== '') {
        $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]/u', '', $newSiteName);
        $slug = $slug ?: 'site-' . uniqid();
        $targetDir = $sitesDir . '/' . $slug;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        file_put_contents($targetDir . '/info.json', json_encode(['name' => $newSiteName, 'url' => $newSiteUrl], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        // 处理图标上传
        if (isset($_FILES['new_site_icon']) && $_FILES['new_site_icon']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['new_site_icon']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'svg', 'ico', 'jpg', 'jpeg', 'webp'])) {
                move_uploaded_file($_FILES['new_site_icon']['tmp_name'], $targetDir . '/icon.' . $ext);
            }
        }
    }

    // 头像上传
    $avatarDir = $dataDir . '/avatar';
    if (!is_dir($avatarDir)) {
        @mkdir($avatarDir, 0755, true);
    }
    if (isset($_FILES['avatar_image']) && $_FILES['avatar_image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['avatar_image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif'])) {
            foreach (glob($avatarDir . '/avatar.*') as $old) { @unlink($old); }
            move_uploaded_file($_FILES['avatar_image']['tmp_name'], $avatarDir . '/avatar.' . $ext);
        }
    }
    if (isset($_FILES['frame_image']) && $_FILES['frame_image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['frame_image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif'])) {
            foreach (glob($avatarDir . '/frame.*') as $old) { @unlink($old); }
            move_uploaded_file($_FILES['frame_image']['tmp_name'], $avatarDir . '/frame.' . $ext);
        }
    }
    // 删除头像框（后台「关闭」用；文件没了前端就不再显示）
    if ($request->get('del_frame', '') === '1') {
        foreach (glob($avatarDir . '/frame.*') as $old) { @unlink($old); }
    }

    // 背景图上传
    $bgDir = $dataDir . '/bg';
    if (isset($_FILES['bg_image']) && $_FILES['bg_image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['bg_image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
            if (!is_dir($bgDir)) @mkdir($bgDir, 0755, true);
            foreach (glob($bgDir . '/*') as $old) { if (is_file($old)) @unlink($old); }
            move_uploaded_file($_FILES['bg_image']['tmp_name'], $bgDir . '/bg.' . $ext);
            $config['bgImage'] = '/data/bg/bg.' . $ext;
        }
    }
    // 清除背景图
    if ($request->get('clear_bg', '') === '1') {
        if (is_dir($bgDir)) {
            foreach (glob($bgDir . '/*') as $old) { if (is_file($old)) @unlink($old); }
        }
        $config['bgImage'] = '';
    }

    // 站点图标 favicon（config 目录下固定文件名，前端各页面按扩展名探测）
    if (isset($_FILES['favicon_file']) && $_FILES['favicon_file']['error'] === UPLOAD_ERR_OK) {
        $favExt = strtolower(pathinfo($_FILES['favicon_file']['name'], PATHINFO_EXTENSION));
        if (!in_array($favExt, ['ico', 'png', 'svg'], true)) {
            \Widget\Notice::alloc()->set(_t('favicon 只支持 .ico / .png / .svg'), 'error');
        } elseif ($_FILES['favicon_file']['size'] > 512 * 1024) {
            \Widget\Notice::alloc()->set(_t('favicon 超过 512KB，请换小一点的'), 'error');
        } else {
            foreach (glob($dataDir . '/config/favicon.*') as $old) { @unlink($old); }
            if (!@move_uploaded_file($_FILES['favicon_file']['tmp_name'], $dataDir . '/config/favicon.' . $favExt)) {
                \Widget\Notice::alloc()->set(_t('favicon 写入失败，请检查 data/config 目录权限'), 'error');
            }
        }
    }

    // 百宝箱装饰图片上传 - 文件夹存储（每个插槽独立文件夹）
    $decoBaseDir = $dataDir . '/treasure/deco';
    $decoSlotMap = [
        'treasureDecoLeft1' => 'left1',
        'treasureDecoLeft2' => 'left2',
        'treasureDecoLeft3' => 'left3',
        'treasureDecoRight1' => 'right1',
        'treasureDecoRight2' => 'right2',
        'treasureDecoRight3' => 'right3',
    ];
    foreach ($decoSlotMap as $slot => $dirName) {
        $folder = $decoBaseDir . '/' . $dirName;
        if (!is_dir($folder)) {
            @mkdir($folder, 0755, true);
        }
        $fileKey = $slot . '_file';
        // 检查是否有文件上传
        if (isset($_FILES[$fileKey]) && is_array($_FILES[$fileKey]) &&
            $_FILES[$fileKey]['error'] === UPLOAD_ERR_OK &&
            !empty($_FILES[$fileKey]['name'])) {
            $ext = strtolower(pathinfo($_FILES[$fileKey]['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'ico'])) {
                // 删除文件夹内所有旧文件
                foreach (glob($folder . '/*') as $old) {
                    if (is_file($old)) @unlink($old);
                }
                $filename = $_FILES[$fileKey]['name'];
                if (move_uploaded_file($_FILES[$fileKey]['tmp_name'], $folder . '/' . $filename)) {
                    $config[$slot] = '/data/treasure/deco/' . $dirName . '/' . $filename;
                }
            }
        }
        // 文本输入为空（用户点击"清除"），清空文件夹
        if (empty($config[$slot])) {
            foreach (glob($folder . '/*') as $old) {
                if (is_file($old)) @unlink($old);
            }
        }
    }
    // 保存 config
    /* 空值不落盘：这些项下次读取会回落到 $defaults，文件里也就不会堆一串 ""。
       注意 $config 本身别过滤，下面渲染和记日志还要读它。 */
    $configToWrite = array_filter($config, static function ($v) {
        return $v !== '' && $v !== null;
    });
    file_put_contents($configFile, json_encode($configToWrite, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

    // 「最近在做」状态条 → data/now/now.json（首页 nowBar，文本为空的行直接丢掉）
    if ($request->get('now_updated') !== null || $request->get('now_text_0') !== null) {
        $nowItems = [];
        for ($ni = 0; $ni < 6; $ni++) {
            $nl = trim((string) $request->get('now_label_' . $ni, ''));
            $nt = trim((string) $request->get('now_text_' . $ni, ''));
            if ($nt === '') {
                continue;
            }
            $nowItems[] = ['label' => $nl, 'text' => $nt];
        }
        $nowOut = [
            'updated' => trim((string) $request->get('now_updated', '')),
            'items'   => $nowItems,
        ];
        $nowDir = $dataDir . '/now';
        if (!is_dir($nowDir)) {
            @mkdir($nowDir, 0755, true);
        }
        @file_put_contents(
            $nowDir . '/now.json',
            json_encode($nowOut, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
        );
    }

    /* 壁纸引擎读的是 data/config/wallpaper.json（场景、亮度、DPR、降档阈值都在那儿，
       允许手工调）。这里只同步「来源」三个键，其余原样保留 ——
       否则每点一次保存，手调过的场景参数就被默认值冲掉了。 */
    $wpCfgFile = $dataDir . '/config/wallpaper.json';
    $wpRuntime = [];
    if (is_file($wpCfgFile)) {
        $decodedWp = json_decode((string)@file_get_contents($wpCfgFile), true);
        if (is_array($decodedWp)) $wpRuntime = $decodedWp;
    }
    $wpRuntime['source'] = $config['wpSource'];
    $wpRuntime['customType'] = $config['wpCustomType'];
    $wpRuntime['customFile'] = $config['wpCustomFile'];
    $wpRuntime['customFileDark'] = $config['wpCustomFileDark'];
    $wpRuntime['customFileLight'] = $config['wpCustomFileLight'];
    if (empty($wpRuntime['customDir'])) $wpRuntime['customDir'] = './wallpapers/';
    if (!is_dir(dirname($wpCfgFile))) @mkdir(dirname($wpCfgFile), 0755, true);
    @file_put_contents($wpCfgFile, json_encode($wpRuntime, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

    // 技能管理
    if (!is_dir($skillsDir)) @mkdir($skillsDir, 0755, true);
    if (!is_dir($iconsDir)) @mkdir($iconsDir, 0755, true);

    // 添加技能
    if ($request->get('add_skill', '') === '1') {
        $name = trim($request->get('skill_name', ''));
        if ($name !== '') {
            $skills = [];
            if (file_exists($skillsFile)) $skills = json_decode(file_get_contents($skillsFile), true) ?: [];
            $id = 'skill-' . time();
            $icon = '';
            if (isset($_FILES['skill_icon']) && $_FILES['skill_icon']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['skill_icon']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['svg', 'png', 'jpg', 'jpeg', 'webp', 'gif'])) {
                    $iconName = $id . '.' . $ext;
                    move_uploaded_file($_FILES['skill_icon']['tmp_name'], $iconsDir . '/' . $iconName);
                    $icon = './data/skills/icons/' . $iconName;
                }
            }
            $skills[] = ['id' => $id, 'name' => $name, 'icon' => $icon];
            file_put_contents($skillsFile, json_encode($skills, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 删除技能
    $deleteSkillId = $request->get('delete_skill', '');
    if ($deleteSkillId !== '' && file_exists($skillsFile)) {
        $skills = json_decode(file_get_contents($skillsFile), true) ?: [];
        $newSkills = [];
        foreach ($skills as $s) {
            if ($s['id'] === $deleteSkillId) {
                if (!empty($s['icon'])) {
                    $iconPath = $dataDir . '/skills/icons/' . basename($s['icon']);
                    if (file_exists($iconPath)) @unlink($iconPath);
                }
            } else {
                $newSkills[] = $s;
            }
        }
        file_put_contents($skillsFile, json_encode(array_values($newSkills), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    // 更新技能排序
    $skillOrder = $request->get('skill_order', '');
    if ($skillOrder !== '' && file_exists($skillsFile)) {
        $ids = array_filter(array_map('trim', explode(',', $skillOrder)));
        if (count($ids) > 0) {
            $skills = json_decode(file_get_contents($skillsFile), true) ?: [];
            $map = [];
            foreach ($skills as $s) $map[$s['id']] = $s;
            $ordered = [];
            foreach ($ids as $id) {
                if (isset($map[$id])) {
                    $ordered[] = $map[$id];
                    unset($map[$id]);
                }
            }
            foreach ($map as $s) $ordered[] = $s;
            file_put_contents($skillsFile, json_encode($ordered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 删除相册
    $deleteAlbum = $request->get('delete_album', '');
    if ($deleteAlbum !== '' && preg_match('/^[a-zA-Z0-9\x{4e00}-\x{9fa5}-]+$/u', $deleteAlbum)) {
        $target = $galleryDir . '/' . $deleteAlbum;
        if (is_dir($target)) {
            array_map('unlink', glob($target . '/*.{jpg,jpeg,png,webp,gif,json}', GLOB_BRACE));
            @rmdir($target);
        }
        \Widget\Notice::alloc()->set(_t('相册已删除'), 'success');
        $response->goBack();
    }

    // 创建相册
    $newAlbumName = trim($request->get('new_album_name', ''));
    if ($newAlbumName !== '') {
        $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]/u', '', $newAlbumName);
        $slug = $slug ?: 'album-' . uniqid();
        $targetDir = $galleryDir . '/' . $slug;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        $albumDate = trim($request->get('new_album_date', date('Y-m')));
        $albumDesc = trim($request->get('new_album_desc', ''));
        $info = ['name' => $newAlbumName, 'date' => $albumDate, 'description' => $albumDesc];
        file_put_contents($targetDir . '/info.json', json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    // 上传图片到相册（时间戳命名）
    $uploadAlbumSlug = $request->get('upload_album_slug', '');
    if ($uploadAlbumSlug !== '' && is_dir($galleryDir . '/' . $uploadAlbumSlug)) {
        if (isset($_FILES['album_images'])) {
            $files = $_FILES['album_images'];
            $count = is_array($files['name']) ? count($files['name']) : 0;
            $now = time();
            for ($i = 0; $i < $count; $i++) {
                if ($files['error'][$i] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg','jpeg','png','webp','gif'])) {
                        $ts = date('Ymd_His', $now + $i);
                        $newName = $ts . '_' . uniqid() . '.' . $ext;
                        $dest = $galleryDir . '/' . $uploadAlbumSlug . '/' . $newName;
                        move_uploaded_file($files['tmp_name'][$i], $dest);
                        touch($dest, $now + $i);
                    }
                }
            }
        }
    }

    // 编辑相册
    $editAlbumSlug = $request->get('edit_album_slug', '');
    if ($editAlbumSlug !== '' && is_dir($galleryDir . '/' . $editAlbumSlug)) {
        $infoFile = $galleryDir . '/' . $editAlbumSlug . '/info.json';
        $info = ['name' => $editAlbumSlug, 'date' => date('Y-m'), 'description' => ''];
        if (file_exists($infoFile)) {
            $existing = json_decode(file_get_contents($infoFile), true);
            if (is_array($existing)) $info = $existing;
        }
        $newDesc = trim($request->get('edit_album_desc', ''));
        $newDate = trim($request->get('edit_album_date', ''));
        if ($newDesc !== '') $info['description'] = $newDesc;
        if ($newDate !== '') $info['date'] = $newDate;
        file_put_contents($infoFile, json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    // 删除照片
    $deletePhotoAlbum = $request->get('delete_photo_album', '');
    $deletePhotoFiles = $request->get('delete_photo_files', []);
    if ($deletePhotoAlbum !== '' && is_array($deletePhotoFiles) && count($deletePhotoFiles) > 0) {
        $targetDir = $galleryDir . '/' . $deletePhotoAlbum;
        if (is_dir($targetDir)) {
            foreach ($deletePhotoFiles as $pf) {
                $pf = basename($pf);
                $path = $targetDir . '/' . $pf;
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    // 百宝箱：添加条目
    $treasureFile = $dataDir . '/treasure/items.json';
    if ($request->get('add_treasure', '') === '1') {
        $cat = trim($request->get('treasure_cat', ''));
        if ($cat === '__new__') {
            $cat = trim($request->get('treasure_cat_new', '未分类'));
        }
        if ($cat === '') $cat = '未分类';
        $newItem = [
            'title' => trim($request->get('treasure_title', '')),
            'desc'  => trim($request->get('treasure_desc', '')),
            'cat'   => $cat,
            'url'   => trim($request->get('treasure_url', '')),
            'tags'  => array_filter(array_map('trim', explode(',', $request->get('treasure_tags', '')))),
            'code'  => $request->get('treasure_code', ''),
        ];
        if ($newItem['title'] !== '') {
            $items = [];
            if (file_exists($treasureFile)) {
                $items = json_decode(file_get_contents($treasureFile), true) ?: [];
            }
            $items[] = $newItem;
            file_put_contents($treasureFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 百宝箱：删除条目
    $deleteTreasureIdx = $request->get('delete_treasure', -1);
    if ($deleteTreasureIdx >= 0 && file_exists($treasureFile)) {
        $items = json_decode(file_get_contents($treasureFile), true) ?: [];
        if (isset($items[$deleteTreasureIdx])) {
            array_splice($items, $deleteTreasureIdx, 1);
            file_put_contents($treasureFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 百宝箱：编辑条目（只覆盖提交的字段，保留 createdAt 等其它键）
    $editTreasureIdx = (int)$request->get('edit_treasure', -1);
    if ($editTreasureIdx >= 0 && file_exists($treasureFile)) {
        $eTitle = trim($request->get('edit_tr_title', ''));
        $items = json_decode(file_get_contents($treasureFile), true) ?: [];
        if ($eTitle !== '' && isset($items[$editTreasureIdx])) {
            $eCat = trim($request->get('edit_tr_cat', ''));
            $items[$editTreasureIdx]['title'] = $eTitle;
            $items[$editTreasureIdx]['desc']  = trim($request->get('edit_tr_desc', ''));
            $items[$editTreasureIdx]['cat']   = $eCat !== '' ? $eCat : '未分类';
            $items[$editTreasureIdx]['url']   = trim($request->get('edit_tr_url', ''));
            $items[$editTreasureIdx]['tags']  = array_values(array_filter(array_map('trim', explode(',', (string)$request->get('edit_tr_tags', '')))));
            $items[$editTreasureIdx]['code']  = (string)$request->get('edit_tr_code', '');
            file_put_contents($treasureFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 百宝箱：重命名分类
    $renameCatOld = trim($request->get('rename_cat_old', ''));
    $renameCatNew = trim($request->get('rename_cat_new', ''));
    if ($renameCatOld !== '' && $renameCatNew !== '' && $renameCatOld !== $renameCatNew && file_exists($treasureFile)) {
        $items = json_decode(file_get_contents($treasureFile), true) ?: [];
        $changed = false;
        foreach ($items as &$it) {
            if (($it['cat'] ?? '') === $renameCatOld) {
                $it['cat'] = $renameCatNew;
                $changed = true;
            }
        }
        if ($changed) {
            file_put_contents($treasureFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 百宝箱：删除分类（将该分类下的条目设为"未分类"）
    $deleteCat = trim($request->get('delete_cat', ''));
    if ($deleteCat !== '' && file_exists($treasureFile)) {
        $items = json_decode(file_get_contents($treasureFile), true) ?: [];
        $changed = false;
        foreach ($items as &$it) {
            if (($it['cat'] ?? '') === $deleteCat) {
                $it['cat'] = '未分类';
                $changed = true;
            }
        }
        if ($changed) {
            file_put_contents($treasureFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 工具箱：保存单个工具的元数据 → 写回 html/tools/<slug>/info.json
    $toolSlug = (string)$request->get('tool_slug', '');
    if ($request->get('save_tool', '') === '1' && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,31}$/', $toolSlug)) {
        $toolDir = $toolsRoot . '/' . $toolSlug;
        if (is_dir($toolDir)) {
            $infoFile = $toolDir . '/info.json';
            // 先读原内容：未知字段（icon、createdAt…）要原样保留，不能整条替换
            $meta = [];
            if (is_file($infoFile)) {
                $old = json_decode((string)@file_get_contents($infoFile), true);
                if (is_array($old)) $meta = $old;
            }

            $name = trim((string)$request->get('tool_name', ''));
            $desc = trim((string)$request->get('tool_desc', ''));
            $cat  = trim((string)$request->get('tool_cat', ''));
            $entry = trim((string)$request->get('tool_entry', ''));
            $tagsRaw  = (string)$request->get('tool_tags', '');
            $orderRaw = trim((string)$request->get('tool_order', ''));
            $hidden   = $request->get('tool_hidden', '') === '1';

            // 留空 = 删掉这个键，让前台按自己的规则兜底（name → <title>，cat → 其他）
            if ($name === '') unset($meta['name']); else $meta['name'] = $name;
            if ($desc === '') unset($meta['desc']); else $meta['desc'] = $desc;
            if ($cat  === '') unset($meta['cat']);  else $meta['cat']  = $cat;

            $tags = array_values(array_filter(array_map('trim', preg_split('/[,，]/u', $tagsRaw)), 'strlen'));
            if ($tags) $meta['tags'] = $tags; else unset($meta['tags']);

            if ($orderRaw === '' || !preg_match('/^-?\d+$/', $orderRaw)) unset($meta['order']);
            else $meta['order'] = (int)$orderRaw;

            // 入口留空交给自动探测；填了就必须是该目录内的真实文件
            if ($entry !== '' && strpos($entry, '..') === false && is_file($toolDir . '/' . $entry)) {
                $meta['entry'] = $entry;
            } elseif ($entry === '') {
                unset($meta['entry']);
            }

            if ($hidden) $meta['hidden'] = true; else unset($meta['hidden']);

            // 空数组会被编码成 []，这里要的是 {} —— 空对象才符合 info.json 的语义
            @file_put_contents(
                $infoFile,
                json_encode($meta ?: (object)[], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n"
            );
        }
    }

    /* 工具箱：手动条目（应急）。
       表单里那份隐藏字段默认 disabled，只有点「添加/保存」时才由 JS 启用，
       所以普通「保存设置」不会误触发这里。 */
    if (!is_dir(dirname($toolsManualFile))) @mkdir(dirname($toolsManualFile), 0755, true);

    // 删除手动条目（独立处理，立即返回，避免顺带提交其它卡片）
    $delManual = trim((string)$request->get('delete_tool_manual', ''));
    if ($delManual !== '' && preg_match('/^\d+$/', $delManual)) {
        $delIdx = (int)$delManual;
        if (isset($toolsManual[$delIdx])) {
            array_splice($toolsManual, $delIdx, 1);
            @file_put_contents(
                $toolsManualFile,
                json_encode(array_values($toolsManual), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n"
            );
            \Widget\Notice::alloc()->set(_t('已删除手动工具条目'), 'success');
        }
        $response->goBack();
    }

    // 新增 / 编辑手动条目：需要「名称 + 链接」都非空
    if ($request->get('save_tool_manual', '') === '1') {
        $miRaw  = trim((string)$request->get('manual_idx', ''));
        $mTitle = trim((string)$request->get('manual_title', ''));
        $mUrl   = trim((string)$request->get('manual_url', ''));

        // 只收站内路径（/、./、../）或 http(s) 外链，挡掉 javascript: / data: 这类伪协议
        if ($mUrl !== '' && !preg_match('#^(/|\./|\.\./|https?://)#i', $mUrl)) {
            $mUrl = '';
        }

        if ($mTitle !== '' && $mUrl !== '') {
            $mTags = array_values(array_filter(array_map('trim', preg_split('/[,，]/u', (string)$request->get('manual_tags', ''))), 'strlen'));
            $mOrderRaw = trim((string)$request->get('manual_order', ''));
            $mItem = [
                'title'  => $mTitle,
                'url'    => $mUrl,
                'cat'    => trim((string)$request->get('manual_cat', '')),
                'desc'   => trim((string)$request->get('manual_desc', '')),
                'tags'   => $mTags,
                'order'  => preg_match('/^-?\d+$/', $mOrderRaw) ? (int)$mOrderRaw : 999,
                'hidden' => $request->get('manual_hidden', '') === '1',
            ];
            if (preg_match('/^\d+$/', $miRaw) && isset($toolsManual[(int)$miRaw])) {
                $toolsManual[(int)$miRaw] = $mItem;
                \Widget\Notice::alloc()->set(_t('手动工具条目已更新'), 'success');
            } else {
                $toolsManual[] = $mItem;
                \Widget\Notice::alloc()->set(_t('已添加手动工具条目'), 'success');
            }
            @file_put_contents(
                $toolsManualFile,
                json_encode(array_values($toolsManual), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n"
            );
        } else {
            \Widget\Notice::alloc()->set(_t('名称和链接都要填，手动条目才会保存'), 'error');
        }
        $response->goBack();
    }

    // 公告管理
    $announceFile = $dataDir . '/announcements/announcements.json';
    if (!is_dir(dirname($announceFile))) @mkdir(dirname($announceFile), 0755, true);

    // 新增公告
    if ($request->get('add_announcement', '') === '1') {
        $title = trim($request->get('ann_title', ''));
        $content = $request->get('ann_content', '');
        if ($title !== '') {
            $items = [];
            if (file_exists($announceFile)) {
                $items = json_decode(file_get_contents($announceFile), true) ?: [];
            }
            $items[] = [
                'id' => 'ann-' . time(),
                'title' => $title,
                'content' => $content,
                'createdAt' => date('Y-m-d'),
                'updatedAt' => date('Y-m-d'),
            ];
            file_put_contents($announceFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 删除公告
    $deleteAnnIdx = $request->get('delete_announcement', -1);
    if ($deleteAnnIdx >= 0 && file_exists($announceFile)) {
        $items = json_decode(file_get_contents($announceFile), true) ?: [];
        if (isset($items[$deleteAnnIdx])) {
            array_splice($items, $deleteAnnIdx, 1);
            file_put_contents($announceFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 重命名公告
    $renameAnnIdx = $request->get('rename_ann_idx', -1);
    $renameAnnTitle = trim($request->get('rename_ann_title', ''));
    if ($renameAnnIdx >= 0 && $renameAnnTitle !== '' && file_exists($announceFile)) {
        $items = json_decode(file_get_contents($announceFile), true) ?: [];
        if (isset($items[$renameAnnIdx])) {
            $items[$renameAnnIdx]['title'] = $renameAnnTitle;
            $items[$renameAnnIdx]['updatedAt'] = date('Y-m-d');
            file_put_contents($announceFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    // 编辑公告（标题+内容）
    $editAnnIdx = $request->get('edit_announcement', -1);
    $editAnnTitle = trim($request->get('edit_ann_title', ''));
    $editAnnContent = $request->get('edit_ann_content', '');
    if ($editAnnIdx >= 0 && $editAnnTitle !== '' && file_exists($announceFile)) {
        $items = json_decode(file_get_contents($announceFile), true) ?: [];
        if (isset($items[$editAnnIdx])) {
            $items[$editAnnIdx]['title'] = $editAnnTitle;
            $items[$editAnnIdx]['content'] = $editAnnContent;
            $items[$editAnnIdx]['updatedAt'] = date('Y-m-d');
            file_put_contents($announceFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        }
    }

    \Widget\Notice::alloc()->set(_t('配置已保存'), 'success');
    $response->goBack();
}

$defaults = [
    'siteName' => '龙腾', 'greeting' => '你好，我是', 'ownerName' => '龙腾',
    'title' => '龙腾的垃圾堆', 'description' => '写代码、写字、写下思考',
    'intro1' => 'Full Stack Developer', 'intro2' => 'Write code. Write words. Think clearly.',
    'homepageLocation' => 'China - Henan', 'homepageRole' => 'Software Engineer',
    'homepageTags' => '前端,后端,开源,写作,跑步,阅读,骑行,摄影',
    'homepageFooter' => '龙腾 © 2026',
    'avatarPath' => './data/avatar/avatar.png',
    'showBilibili' => '1', 'showSnake' => '1', 'snakeSpeed' => '2.4', 'showQuotes' => '1', 'showAvatar' => '1',
    'showFrame' => '1',
    'darkModeDefault' => 'Light',
    'quotesFile' => 'lezi.json', 'quotesSpeed' => '80',
    'bilibiliMid' => '1030667057', 'githubCacheTtl' => '3600',
    'siteBlogName' => '博客', 'siteBlogDesc' => '技术文章与生活随笔', 'siteBlogLink' => './blog/',
    'siteGalleryName' => '相册', 'siteGalleryDesc' => '镜头下的瞬间', 'siteGalleryLink' => './gallery/',
    'siteOpenName' => '开源', 'siteOpenDesc' => '我开源的代码与小工具', 'siteOpenLink' => './opensource/',
    'siteWikiName' => '百宝箱', 'siteWikiDesc' => '杂七杂八的收藏', 'siteWikiLink' => './treasure/',
    'treasureTitle' => '百宝箱',
    'toolboxTitle' => '工具箱', 'toolboxSub' => '在本站直接就能用的小工具',
    'treasureDecoShow' => '0',
    'treasureDecoLeft1' => '', 'treasureDecoLeft2' => '', 'treasureDecoLeft3' => '',
    'treasureDecoRight1' => '', 'treasureDecoRight2' => '', 'treasureDecoRight3' => '',
    'customHeadCode' => '', 'customCss' => '',
    'bgImage' => '', 'bgBlur' => '0', 'bgOverlayOpacity' => '0.85', 'themeColor' => '',
    'bgSize' => '', 'bgPosition' => '', 'bgAttachment' => '', 'itemBgAlpha' => '',
    // 壁纸毛玻璃遮罩（仅暗色）：留空 = 关闭，模糊 18px、遮罩 35%
    'wpScrim' => '', 'wpScrimBlur' => '', 'wpScrimOpacity' => '', 'wpScrimScope' => '',
    // 动态壁纸来源：default = 内置 WebGL 场景；custom = 上传的视频 / HTML
    // customFile 通用、customFileDark / customFileLight 明暗各一张（留空回落通用）
    'wpSource' => 'default', 'wpCustomType' => 'video', 'wpCustomFile' => '',
    'wpCustomFileDark' => '', 'wpCustomFileLight' => '',
    'themeColorDark' => '', 'bgColorLight' => '', 'bgColorDark' => '',
    'itemBgLight' => '', 'itemBgDark' => '', 'itemHoverLight' => '', 'itemHoverDark' => '',
    'textColorLight' => '', 'textColorDark' => '', 'itemTextLight' => '', 'itemTextDark' => '',
    'footerColorLight' => '', 'footerColorDark' => '',
    'sectionTitleLight' => '', 'sectionTitleDark' => '',
    'cardRadius' => '', 'cardShadow' => '', 'contentWidth' => '', 'baseFontSize' => '', 'fontFamily' => '',
    // 界面风格与 UI 效果：留空 = 跟随所选风格（见 static/js/theme.js 的 SKIN_DEFAULTS）
    'uiSkin' => 'classic', 'glassOn' => '', 'grainOn' => '', 'motionOn' => '', 'cardBorder' => '',
    'accentFollowSkin' => '1',
    'uiLayout' => 'default',
];
$savedConfig = json_decode(@file_get_contents($configFile), true) ?: [];
/* 空串一律当「没设置」。保存时未填的项会被写成 ""，若不在这里滤掉，
   array_merge 会让它盖掉 $defaults —— 表现为后台输入框全是空白，看着像没有这个设置项。 */
$savedConfig = array_filter($savedConfig, static function ($v) {
    return $v !== '' && $v !== null;
});
$config = array_merge($defaults, $savedConfig);

/* 壁纸的「来源」三项真正的存放处是 data/config/wallpaper.json（引擎直接读它）。
   表单里也留了一份在 config.json，但以 wallpaper.json 为准，
   否则手工改过 wallpaper.json 之后，后台显示的还是旧值。 */
$wpCfgFile = $dataDir . '/config/wallpaper.json';
if (is_file($wpCfgFile)) {
    $wpRuntime = json_decode((string)@file_get_contents($wpCfgFile), true);
    if (is_array($wpRuntime)) {
        if (isset($wpRuntime['source']))          $config['wpSource']          = (string)$wpRuntime['source'];
        if (isset($wpRuntime['customType']))      $config['wpCustomType']      = (string)$wpRuntime['customType'];
        if (isset($wpRuntime['customFile']))      $config['wpCustomFile']      = (string)$wpRuntime['customFile'];
        if (isset($wpRuntime['customFileDark']))  $config['wpCustomFileDark']  = (string)$wpRuntime['customFileDark'];
        if (isset($wpRuntime['customFileLight'])) $config['wpCustomFileLight'] = (string)$wpRuntime['customFileLight'];
    }
}

// 自动扫描百宝箱装饰文件夹，若 config 中某插槽为空但文件夹内有文件则自动填入
$decoBaseDir = $dataDir . '/treasure/deco';
$decoSlotMap = [
    'treasureDecoLeft1' => 'left1',
    'treasureDecoLeft2' => 'left2',
    'treasureDecoLeft3' => 'left3',
    'treasureDecoRight1' => 'right1',
    'treasureDecoRight2' => 'right2',
    'treasureDecoRight3' => 'right3',
];
$validDecoExts = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'ico'];
foreach ($decoSlotMap as $slot => $dirName) {
    if (empty($config[$slot])) {
        $folder = $decoBaseDir . '/' . $dirName;
        if (is_dir($folder)) {
            $files = glob($folder . '/*');
            $valid = array_values(array_filter($files, function($f) use ($validDecoExts) {
                $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                return in_array($ext, $validDecoExts);
            }));
            if (count($valid) === 1) {
                $config[$slot] = '/data/treasure/deco/' . $dirName . '/' . basename($valid[0]);
            }
        }
    }
}

$yesNo = ['1' => '显示', '0' => '隐藏'];
$themes = ['Light' => '亮色', 'Dark' => '深色'];

// 可选界面风格（皮肤）—— 需与 static/css/skins.css、static/js/theme.js 保持一致
$skinOptions = [
    'classic' => [
        'name' => '经典',
        'desc' => '改动前的原版外观：暖橙强调色、中等圆角、无额外装饰。保守稳妥的默认选择。',
        'tags' => ['原版外观', '安全回退'],
        'swatch' => ['#f5f5f0', '#ffffff', '#c07050'],
        'radius' => '13px',
    ],
    'paper' => [
        'name' => '纸感',
        'desc' => '暖米纸底 + 衬线展示字 + 小圆角发丝描边。留白多、几乎不用阴影，读起来像一本排版讲究的杂志。',
        'tags' => ['编辑风', '暖调', '细描边'],
        'swatch' => ['#f7f3ec', '#fffefb', '#b0501c'],
        'radius' => '4px',
    ],
    'nocturne' => [
        'name' => '夜幕',
        'desc' => '冷调深色 + 大圆角 + 强毛玻璃，配青玉色点缀与带色投影，背景有极淡的环境光晕。',
        'tags' => ['深色', '毛玻璃', '青玉色'],
        'swatch' => ['#0b0e12', '#171d27', '#2ec4b6'],
        'radius' => '16px',
    ],
    'brutalist' => [
        'name' => '粗野',
        'desc' => '纯黑白高对比 + 2px 硬描边 + 零圆角 + 等宽字体；悬停时整块位移并压出实色阴影。',
        'tags' => ['高对比', '硬边框', '等宽字'],
        'swatch' => ['#ffffff', '#f2f2f2', '#d43d1a'],
        'radius' => '0px',
    ],
];

// 每套风格的推荐效果（仅用于界面提示，与 theme.js 的 SKIN_DEFAULTS 对应）
$skinEffectHints = [
    'classic' => '毛玻璃关 / 颗粒关 / 圆角 13px',
    'paper' => '毛玻璃关 / 颗粒开 / 圆角 4px',
    'nocturne' => '毛玻璃开(16px) / 颗粒开 / 圆角 16px',
    'brutalist' => '毛玻璃关 / 颗粒关 / 圆角 0px',
];

// 当前生效的界面风格（非法值一律回退到 classic）
$curSkin = isset($skinOptions[$config['uiSkin']]) ? $config['uiSkin'] : 'classic';

// 强调色是否跟随所选风格（默认跟随；空值也视为跟随）
$accentFollow = ($config['accentFollowSkin'] ?? '1') !== '0';

// ---------------------------------------------------------------------------
// 可选界面布局 —— 需与 static/css/layouts.css、static/js/theme.js 保持一致
// 布局与皮肤是两层正交的东西：皮肤管颜色，布局管排布，可自由组合。
// 'wire' 决定卡片里那张线框图怎么画（CSS 见下方 .ly-wire-*）。
// ---------------------------------------------------------------------------
$layoutOptions = [
    'default' => [
        'name' => '原版',
        'desc' => '改动前的左右双栏结构：左侧 sticky 信息栏 + 右侧通栏内容。任何皮肤都能套。',
        'tags' => ['原版结构', '安全回退'],
        'wire' => 5,
    ],
    'rail' => [
        'name' => '侧轨',
        'desc' => '左栏整屏固定、自带滚动条，内容整体右移；项目卡变成整行横条，小节标题带左侧色条。导航始终可见。',
        'tags' => ['固定侧栏', '纵向流', '长内容'],
        'wire' => 5,
    ],
    'gazette' => [
        'name' => '杂志',
        'desc' => '左栏抽平成吸顶的横向导航条；正文改成左右双栏——公告在左、技能在右，项目卡放大成两列大卡。版面张力最强。',
        'tags' => ['顶部导航', '双栏', '大卡片'],
        'wire' => 4,
    ],
    'poster' => [
        'name' => '海报',
        'desc' => '头像升为主视觉，内容居中收窄成单栏；标签与站点导航下沉到内容下方，变成一排居中胶囊。名片式呈现。',
        'tags' => ['单栏居中', '头像主视觉', '导航在下'],
        'wire' => 3,
    ],
];

// 当前生效的界面布局（非法值一律回退到 default）
$curLayout = isset($layoutOptions[$config['uiLayout']]) ? $config['uiLayout'] : 'default';

$quoteFiles = [];
$notesDir = $dataDir . '/notes';
if (is_dir($notesDir)) {
    foreach (glob($notesDir . '/*.json') as $f) {
        if (basename($f) !== 'config.json') {
            $quoteFiles[basename($f)] = basename($f);
        }
    }
}

include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'header.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'menu.php';
?>
<main class="main">
    <div class="body container">
        <?php include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'page-title.php'; ?>
        <div class="row typecho-page-main" role="form">
            <div class="col-mb-12">
                <form id="homepage-config-form" method="post" enctype="multipart/form-data" action="<?php echo $currentUrl; ?>">
                    <input type="hidden" name="_" value="<?php echo $formToken; ?>">
                    <style>
                    /* Typecho 后台自身没有定义这些变量（原有卡片因此是透明、无边框的），这里补齐 */
                    /* --border 控件/卡片边线，--line 卡内浅分隔，--divider 结构性大分隔（侧栏、标题区、保存条） */
                    #homepage-config-form { --primary:#467B96; --bg:#ffffff; --border:#d3dae2; --text:#2f3540; --gray:#7c8590;
                        --line:#dfe4ea; --divider:#c3ccd6; --soft:#f7f9fa; --shadow-sm:0 1px 3px rgba(16,24,40,.07);
                        --shadow-md:0 6px 20px rgba(16,24,40,.09) }
                    /* ===== 固定框架：左侧分区栏 + 右侧详情页，整页不再滚动 =====
                       高度锁在视口内：左栏自己滚、右侧只有内容区滚，顶部标题与底部保存条永远可见。
                       左右用 50%-50vw 撑出容器，贴窗口两边（Typecho 容器本身居中留了 125px）。
                       所有分区卡片始终留在 DOM 里（只切显隐），表单提交不会丢字段。 */
                    #homepage-config-form .hp-layout { display:grid; grid-template-columns:238px minmax(0,1fr); gap:0; height:calc(100vh - 172px); min-height:520px; align-items:stretch;
                        margin-left:calc(50% - 50vw); margin-right:calc(50% - 50vw);
                        border-top:1px solid var(--divider); border-bottom:1px solid var(--divider); background:var(--bg) }
                    #homepage-config-form .hp-side { display:flex; flex-direction:column; min-height:0; overflow:auto; padding:12px 14px 18px;
                        background:linear-gradient(180deg,#fbfcfd 0%,#eef2f6 100%); border-right:1px solid var(--divider) }
                    #homepage-config-form .hp-side-g { display:flex; align-items:center; gap:7px; font-size:11px; font-weight:700; color:var(--gray); letter-spacing:.1em; padding:1.15em 12px .35em }
                    #homepage-config-form .hp-side-g::before { content:''; width:13px; height:1.5px; border-radius:1px; background:currentColor; opacity:.62; flex-shrink:0 }
                    #homepage-config-form .hp-side-g:first-of-type { padding-top:.5em }
                    #homepage-config-form .hp-side a { position:relative; display:block; padding:.5em 12px; border-radius:7px; font-size:14px; color:#4a515b; text-decoration:none; line-height:1.45;
                        transition:background .15s,color .15s,box-shadow .15s,transform .12s }
                    #homepage-config-form .hp-side a:hover { background:rgba(16,24,40,.05); color:var(--text) }
                    #homepage-config-form .hp-side a.active { background:color-mix(in srgb, var(--primary) 13%, transparent); color:var(--primary); font-weight:600;
                        box-shadow:inset 0 0 0 1px color-mix(in srgb, var(--primary) 20%, transparent) }
                    #homepage-config-form .hp-side a.active::before { content:''; position:absolute; left:0; top:.62em; bottom:.62em; width:3px; border-radius:2px;
                        background:linear-gradient(180deg,var(--primary),color-mix(in srgb, var(--primary) 55%, #fff)) }

                    #homepage-config-form .hp-main { display:flex; flex-direction:column; min-width:0; min-height:0; height:100%; overflow:hidden; background:var(--soft) }
                    #homepage-config-form .hp-pane-head { flex:0 0 auto; padding:1.25em 1.9em 1.1em;
                        background:linear-gradient(180deg, color-mix(in srgb, var(--primary) 7%, #fff) 0%, #ffffff 92%); border-bottom:1px solid var(--divider) }
                    #homepage-config-form .hp-pane-head h2 { display:flex; align-items:center; gap:.5em; margin:0; padding:0; font-size:1.42em; font-weight:700; color:var(--text); letter-spacing:.01em; line-height:1.3 }
                    #homepage-config-form .hp-pane-head h2::before { content:''; width:4px; height:1.02em; border-radius:2px; flex-shrink:0;
                        background:linear-gradient(180deg,var(--primary),color-mix(in srgb, var(--primary) 45%, #fff)) }
                    #homepage-config-form .hp-pane-head p { margin:.45em 0 0; padding-left:calc(4px + .5em); font-size:.95em; font-weight:500; color:#3b434e; line-height:1.6; letter-spacing:.005em }
                    #homepage-config-form .hp-pane-body { flex:1 1 auto; min-height:0; overflow:auto; padding:1.3em 1.8em 1.6em; scrollbar-gutter:stable }
                    #homepage-config-form .hp-pane-body::-webkit-scrollbar,
                    #homepage-config-form .hp-side::-webkit-scrollbar { width:8px; height:8px }
                    #homepage-config-form .hp-pane-body::-webkit-scrollbar-thumb,
                    #homepage-config-form .hp-side::-webkit-scrollbar-thumb { background:var(--border); border-radius:4px }
                    #homepage-config-form .hp-pane-body::-webkit-scrollbar-thumb:hover,
                    #homepage-config-form .hp-side::-webkit-scrollbar-thumb:hover { background:var(--gray) }
                    #homepage-config-form .hp-pane-body::-webkit-scrollbar-track,
                    #homepage-config-form .hp-side::-webkit-scrollbar-track { background:transparent }
                    /* 单卡显示时它自己就是最后一块，收掉多余下边距 */
                    #homepage-config-form.hp-ready .section-card.is-on { margin-bottom:0 }

                    /* 单区显示：只有 JS 成功接管后才生效，万一脚本失败全部卡片照常可见 */
                    #homepage-config-form.hp-ready .hp-group-head { display:none }
                    #homepage-config-form.hp-ready .section-card { display:none }
                    #homepage-config-form.hp-ready .section-card.is-on { display:grid }
                    #homepage-config-form.hp-ready .section-card > h3 { display:none }

                    /* ===== 分组标题 ===== */
                    #homepage-config-form .hp-group-head { display:flex; align-items:center; gap:.7em; margin:2.1em 0 .85em; scroll-margin-top:64px }
                    #homepage-config-form .hp-group-head.first { margin-top:.2em }
                    #homepage-config-form .hp-group-head .bar { width:4px; height:1.45em; border-radius:2px; background:var(--primary); flex-shrink:0 }
                    #homepage-config-form .hp-group-head h2 { margin:0; padding:0; font-size:1.04em; font-weight:700; color:var(--text); letter-spacing:.02em }
                    #homepage-config-form .hp-group-head .hint { margin-left:auto; font-size:.82em; color:var(--gray); text-align:right }

                    /* ===== 卡片 ===== */
                    #homepage-config-form .section-card { background:var(--bg); border:1px solid var(--border); border-radius:12px; padding:1.4em 1.7em 1.5em; margin-bottom:.9em;
                        box-shadow:var(--shadow-sm); transition:border-color .2s,box-shadow .2s }
                    #homepage-config-form .section-card:hover { border-color:color-mix(in srgb, var(--primary) 34%, var(--border)); box-shadow:var(--shadow-md) }
                    #homepage-config-form .section-card h3 { display:flex; align-items:center; gap:.5em; margin:0 0 .7em; padding:0 0 .55em; border:none; border-bottom:1px solid var(--divider); color:var(--text); font-size:1em; font-weight:700 }
                    #homepage-config-form .section-card h3::before { content:''; width:3px; height:.95em; border-radius:2px; background:var(--primary); flex-shrink:0 }
                    #homepage-config-form .section-card > .description { color:var(--gray); font-size:.86em; margin:0 0 .95em }

                    /* ===== 表单元素 ===== */
                    #homepage-config-form .typecho-label { display:block; font-weight:600; font-size:.92em; color:var(--text); margin:.9em 0 0 }
                    /* ===== 卡片内部：左标签 + 右控件，一行一个字段 ===== */
                    /* 标签列宽用 fit-content：短标签保持 118px 不浪费，长标签自动放宽但不超过 230px（一次只显示一张卡，列宽差异看不出） */
                    #homepage-config-form .section-card { display:grid; grid-template-columns:fit-content(230px) minmax(0,1fr); column-gap:18px; row-gap:2px; align-items:start }
                    #homepage-config-form .section-card > * { grid-column:2 }
                    #homepage-config-form .section-card > .typecho-label { grid-column:1; min-width:118px; margin:0; padding:9px 0 0; text-align:right; font-weight:400; font-size:.86em; color:#6b7480;
                        line-height:1.45; letter-spacing:.01em; word-break:keep-all; transition:color .15s }
                    #homepage-config-form .section-card > h3,
                    #homepage-config-form .section-card > h4,
                    #homepage-config-form .section-card > p,
                    #homepage-config-form .section-card > table,
                    #homepage-config-form .section-card > hr,
                    #homepage-config-form .section-card > form,
                    #homepage-config-form .section-card > ul,
                    #homepage-config-form .section-card > ol,
                    #homepage-config-form .section-card > div,
                    #homepage-config-form .section-card > .grid-2,
                    #homepage-config-form .section-card > .hp-skill-grid,
                    #homepage-config-form .section-card > input[type=hidden] { grid-column:1/-1 }
                    #homepage-config-form .section-card > .text,
                    #homepage-config-form .section-card > select.text,
                    #homepage-config-form .section-card > textarea.text { margin:4px 0 }
                    #homepage-config-form .section-card > input[type=file] { margin:6px 0 }
                    /* 说明文字直接落在控件那一列，不再写死 118+16 的偏移，标签列变宽也不会错位 */
                    #homepage-config-form .section-card > .description { grid-column:2; margin:1px 0 6px; font-size:.86em; font-weight:500; line-height:1.65; color:#4b545f }
                    #homepage-config-form .section-card > h3 + .description { grid-column:1/-1; margin:-.15em 0 1.1em; padding:0 0 .9em; border-bottom:1px solid var(--border);
                        font-size:1.02em; font-weight:600; line-height:1.65; color:#212936; letter-spacing:.005em }
                    #homepage-config-form .section-card > h4 + .description { grid-column:1/-1; margin:-.1em 0 .85em }
                    #homepage-config-form .text, #homepage-config-form select.text { margin-top:.3em; width:100%; box-sizing:border-box; border:1px solid #cbd3dc; border-radius:8px; padding:.5em .8em;
                        background:#fff; color:var(--text); box-shadow:inset 0 1px 1px rgba(16,24,40,.05);
                        transition:border-color .18s,box-shadow .18s }
                    #homepage-config-form .text:hover:not(:focus),
                    #homepage-config-form select.text:hover:not(:focus) { border-color:#aab4c0 }
                    /* 后台全局 select{height:28px} 会把带 padding 的下拉框文字裁掉，这里显式给足高度并与输入框对齐 */
                    #homepage-config-form select.text { height:32px; padding:0 .8em; line-height:1.5; vertical-align:middle }
                    #homepage-config-form .text:focus, #homepage-config-form select.text:focus { border-color:var(--primary); background:#fff;
                        box-shadow:0 0 0 3px color-mix(in srgb, var(--primary) 16%, transparent); outline:none }
                    #homepage-config-form textarea.text { min-height:74px; line-height:1.6; resize:vertical }
                    #homepage-config-form input[type="color"] { border:1px solid var(--border); border-radius:8px; cursor:pointer; box-shadow:var(--shadow-sm) }
                    #homepage-config-form .grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:.9em 1.2em; margin-top:.9em }
                    #homepage-config-form .description { margin-top:.28em; color:var(--gray); font-size:.84em }

                    /* ===== 界面风格选择卡片 ===== */
                    #homepage-config-form .skin-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:.9em; margin:.5em 0 .2em }
                    #homepage-config-form .skin-card { position:relative; display:flex; gap:.85em; align-items:center; padding:.8em .9em; border:1.5px solid var(--border); border-radius:10px; cursor:pointer; transition:border-color .18s,box-shadow .18s,background .18s }
                    #homepage-config-form .skin-card:hover { border-color:color-mix(in srgb, var(--primary) 45%, var(--border)) }
                    #homepage-config-form .skin-card.is-active,
                    #homepage-config-form .skin-card:has(input:checked) { border-color:var(--primary); background:color-mix(in srgb, var(--primary) 5%, var(--bg)); box-shadow:0 0 0 3px color-mix(in srgb, var(--primary) 14%, transparent) }
                    #homepage-config-form .skin-card input { position:absolute; opacity:0; width:0; height:0; pointer-events:none }
                    #homepage-config-form .skin-prev { width:54px; height:54px; flex-shrink:0; display:block; overflow:hidden; border:1px solid var(--border) }
                    #homepage-config-form .skin-prev-bg { display:flex; align-items:center; justify-content:center; width:100%; height:100% }
                    #homepage-config-form .skin-prev-card { width:62%; height:62%; display:flex; align-items:flex-end; padding:5px; box-sizing:border-box }
                    #homepage-config-form .skin-prev-card i { display:block; width:100%; height:4px; border-radius:2px }
                    #homepage-config-form .skin-info { display:flex; flex-direction:column; gap:.18em; min-width:0 }
                    #homepage-config-form .skin-info b { font-size:.95em; color:var(--text); font-weight:700 }
                    #homepage-config-form .skin-info em { font-style:normal; font-size:.8em; color:var(--gray); line-height:1.5 }
                    #homepage-config-form .skin-tags { display:flex; gap:.3em; flex-wrap:wrap; margin-top:.1em }
                    #homepage-config-form .skin-tags i { font-style:normal; font-size:.72em; padding:1px 6px; border-radius:4px; background:color-mix(in srgb, var(--primary) 11%, transparent); color:var(--primary) }
                    @media (max-width:768px) { #homepage-config-form .skin-grid { grid-template-columns:1fr } }

                    /* ===== 布局线框图（界面布局卡片用） ===== */
                    #homepage-config-form .ly-prev { width:86px; height:56px; border-radius:7px; border-color:var(--border) }
                    #homepage-config-form .ly-prev .skin-prev-bg { background:none; padding:6px; box-sizing:border-box }
                    #homepage-config-form .ly-wire { display:grid; gap:4px; width:100%; height:100% }
                    #homepage-config-form .ly-wire b { display:block; border-radius:3px; background:color-mix(in srgb, var(--text) 16%, transparent) }
                    /* 主干结构用强调色标出来，一眼看出「哪边在主导」 */
                    #homepage-config-form .ly-wire b:nth-child(1) { background:color-mix(in srgb, var(--primary) 55%, transparent) }
                    /* 原版：左侧信息栏 + 右侧 2×2 卡片网格 */
                    #homepage-config-form .ly-wire-default { grid-template-columns:.9fr 1.15fr 1.15fr; grid-template-rows:repeat(2,1fr) }
                    #homepage-config-form .ly-wire-default b:nth-child(1) { grid-area:1/1/3/2 }
                    /* 侧轨：左侧通高竖条 + 右侧整行横条 */
                    #homepage-config-form .ly-wire-rail { grid-template-columns:.7fr 3fr; grid-template-rows:repeat(4,1fr) }
                    #homepage-config-form .ly-wire-rail b:nth-child(1) { grid-area:1/1/5/2 }
                    /* 杂志：顶部通栏导航 + 下方左右双栏 */
                    #homepage-config-form .ly-wire-gazette { grid-template-columns:1fr 1fr; grid-template-rows:.8fr 1fr 1fr }
                    #homepage-config-form .ly-wire-gazette b:nth-child(1) { grid-area:1/1/2/3 }
                    #homepage-config-form .ly-wire-gazette b:nth-child(2) { grid-area:2/1/4/2 }
                    /* 海报：左右留白 + 居中单栏 */
                    #homepage-config-form .ly-wire-poster { grid-template-columns:1fr 2.6fr 1fr; grid-template-rows:repeat(3,1fr) }
                    #homepage-config-form .ly-wire-poster b:nth-child(1) { grid-area:1/2/2/3 }
                    #homepage-config-form .ly-wire-poster b:nth-child(2) { grid-area:2/2/3/3 }
                    #homepage-config-form .ly-wire-poster b:nth-child(3) { grid-area:3/2/4/3 }

                    /* ===== 技能管理卡片 =====
                       注意：原来这里用的是 --item_bg_color / --item_hover_color / --main_text_color，
                       这三个变量只在前台的 root.css 里存在，后台没有 → 全部失效（卡片透明、无边框）。
                       改为使用本页自己的 --bg / --border / --text。 */
                    #homepage-config-form .hp-skill-grid { display:flex; flex-wrap:wrap; gap:.7em; margin:0 0 .6em }
                    #homepage-config-form .hp-skill-card { position:relative; display:flex; flex-direction:column; align-items:center; gap:.35em; width:96px; padding:.85em .5em .6em; border:1px solid var(--border); border-radius:10px; background:color-mix(in srgb, var(--primary) 4%, var(--bg)); cursor:grab; user-select:none; transition:border-color .18s,box-shadow .18s,opacity .18s }
                    #homepage-config-form .hp-skill-card:hover { border-color:color-mix(in srgb, var(--primary) 45%, var(--border)); box-shadow:0 3px 10px rgba(0,0,0,.07) }
                    #homepage-config-form .hp-skill-card.dragging { opacity:.4; cursor:grabbing }
                    #homepage-config-form .hp-skill-card .hp-drag { position:absolute; top:2px; left:4px; font-size:.7em; line-height:1; color:var(--gray); opacity:.45 }
                    #homepage-config-form .hp-skill-ico { width:42px; height:42px; display:flex; align-items:center; justify-content:center; border-radius:8px; background:var(--bg); border:1px solid var(--border); overflow:hidden }
                    #homepage-config-form .hp-skill-ico img { width:100%; height:100%; object-fit:contain }
                    #homepage-config-form .hp-skill-ico b { font-size:1.05em; font-weight:700; color:var(--primary); line-height:1 }
                    #homepage-config-form .hp-skill-name { font-size:.82em; color:var(--text); text-align:center; line-height:1.3; max-width:100%; word-break:break-all }
                    #homepage-config-form .hp-skill-del { font-size:.72em; color:#c0392b; background:none; border:none; padding:2px 7px; border-radius:5px; cursor:pointer; transition:background .15s }
                    #homepage-config-form .hp-skill-del:hover { background:rgba(192,57,43,.1) }
                    #homepage-config-form .hp-skill-hint { font-size:.8em; color:var(--gray); margin:-.2em 0 .7em }

                    /* ===== 表格 =====
                       注意：插件里用的是 .crud-table，但 Typecho 后台只定义了 .typecho-list-table，
                       所以这些表格原本完全没样式（列挤在一起、没有分隔线）。这里补全。 */
                    #homepage-config-form table.crud-table,
                    #homepage-config-form table.typecho-table { width:100%; border-collapse:separate; border-spacing:0; margin:.35em 0 1.1em; table-layout:auto;
                        border:1px solid var(--border); border-radius:9px }
                    #homepage-config-form table.crud-table th,
                    #homepage-config-form table.typecho-table th { background:#eef2f6; font-weight:600; color:#5d6773; text-align:left; font-size:.84em; letter-spacing:.03em;
                        padding:.68em .9em; border-bottom:1px solid var(--divider); white-space:nowrap }
                    #homepage-config-form table.crud-table th:first-child,
                    #homepage-config-form table.typecho-table th:first-child { border-top-left-radius:8px }
                    #homepage-config-form table.crud-table th:last-child,
                    #homepage-config-form table.typecho-table th:last-child { border-top-right-radius:8px }
                    #homepage-config-form table.crud-table td,
                    #homepage-config-form table.typecho-table td { padding:.66em .9em; border-top:1px solid var(--border); color:var(--text); vertical-align:middle; word-break:normal; overflow-wrap:anywhere; font-size:.92em }
                    #homepage-config-form table.crud-table tbody tr:first-child td,
                    #homepage-config-form table.typecho-table tbody tr:first-child td { border-top:none }
                    #homepage-config-form table.crud-table tbody tr,
                    #homepage-config-form table.typecho-table tbody tr { transition:background .15s }
                    #homepage-config-form table.crud-table tbody tr:hover,
                    #homepage-config-form table.typecho-table tbody tr:hover { background:color-mix(in srgb, var(--primary) 5%, transparent) }
                    /* 工具箱表格要挤 7 列，内边距和控件高度都收一档，否则描述列会被压到看不全 */
                    #homepage-config-form table.tool-table th,
                    #homepage-config-form table.tool-table td { padding:.5em .55em }
                    #homepage-config-form table.tool-table th:first-child { padding-left:.9em }
                    #homepage-config-form table.tool-table td .text { margin:0; padding:.34em .5em; font-size:1em; min-height:0 }
                    /* 窄屏放不下 8 列时横向滚动，而不是把每个单元格挤成竖排 */
                    #homepage-config-form .tool-scroll { width:100%; overflow-x:auto; margin:.35em 0 1.1em; -webkit-overflow-scrolling:touch }
                    #homepage-config-form .tool-scroll > table.crud-table { margin:0 }
                    @media (max-width:1100px) {
                        #homepage-config-form table.tool-table { min-width:680px }
                        #homepage-config-form table.tool-table th,
                        #homepage-config-form table.tool-table td { white-space:nowrap }
                    }

                    /* ===== 工具包上传（拖拽区 + 进度条） ===== */
                    #homepage-config-form .hp-up { border:1px solid var(--border); border-radius:10px; padding:1em 1.2em 1.1em;
                        margin:.3em 0 0; background:var(--bg) }
                    #homepage-config-form .hp-up-drop { display:flex; flex-direction:column; align-items:center; gap:.4em;
                        padding:1.5em 1em; border:1.5px dashed var(--border); border-radius:9px; background:var(--soft);
                        text-align:center; cursor:pointer; transition:border-color .15s,background .15s }
                    #homepage-config-form .hp-up-drop:hover,
                    #homepage-config-form .hp-up-drop.is-over { border-color:var(--primary);
                        background:color-mix(in srgb, var(--primary) 6%, #fff) }
                    #homepage-config-form .hp-up-ico { font-size:1.5em; line-height:1; color:var(--primary); opacity:.85 }
                    #homepage-config-form .hp-up-main { font-size:.95em; color:var(--text); display:flex; align-items:center; gap:.45em; flex-wrap:wrap; justify-content:center }
                    #homepage-config-form .hp-up-name { font-size:.86em; color:var(--gray); word-break:break-all; max-width:100% }
                    #homepage-config-form .hp-up-name.has { color:var(--text); font-weight:600 }
                    #homepage-config-form .hp-up-tip { font-size:.78em; color:var(--gray); line-height:1.5 }
                    #homepage-config-form .hp-up-opts { margin-top:.9em }
                    #homepage-config-form .hp-up-chk { font-weight:400; display:inline-flex; align-items:center; gap:.45em;
                        cursor:pointer; font-size:.92em; color:var(--text) }
                    #homepage-config-form .hp-up-act { display:flex; align-items:center; gap:.8em; margin-top:1em; flex-wrap:wrap }
                    #homepage-config-form .hp-up-state { font-size:.86em; color:var(--gray) }
                    #homepage-config-form .hp-up-progress { display:none; height:8px; border-radius:5px;
                        background:#e4e9ef; overflow:hidden; margin-top:.85em }
                    #homepage-config-form .hp-up-progress.on { display:block }
                    #homepage-config-form .hp-up-bar { height:100%; width:0; border-radius:5px; transition:width .18s;
                        background:linear-gradient(90deg,var(--primary),color-mix(in srgb, var(--primary) 78%, #fff)) }
                    #homepage-config-form .hp-up-result { display:none; margin-top:.85em; padding:.72em .95em;
                        border-radius:8px; font-size:.9em; line-height:1.7; word-break:break-word }
                    #homepage-config-form .hp-up-result.ok { display:block; color:#1d6440;
                        background:color-mix(in srgb, #2f9e63 10%, #fff);
                        border:1px solid color-mix(in srgb, #2f9e63 38%, #fff) }
                    #homepage-config-form .hp-up-result.err { display:block; color:#8e2b24;
                        background:color-mix(in srgb, #c0392b 9%, #fff);
                        border:1px solid color-mix(in srgb, #c0392b 34%, #fff) }
                    #homepage-config-form .hp-up-result code { background:rgba(16,24,40,.07); padding:1px 4px; border-radius:3px; font-size:.94em }
                    #homepage-config-form .hp-up-result .btn { margin-left:.4em; vertical-align:baseline }
                                        /* 表格里的操作按钮统一成小号；只有带 style="color:red" 的删除按钮做描边降噪
                       （编辑/重命名按钮不带内联 red，保持普通按钮外观）
                       内联 color:red 优先级最高，这里用 !important 换成柔和的砖红 */
                    #homepage-config-form table.crud-table td .btn { margin-right:.2em; padding:.3em .72em; font-size:.82em; border-radius:6px; box-shadow:none;
                        transition:background .15s,color .15s,border-color .15s }
                    #homepage-config-form table.crud-table td .btn[style*="color:red"] { background:transparent; color:#b4453b !important;
                        border:1px solid rgba(180,69,59,.26) }
                    #homepage-config-form table.crud-table td .btn[style*="color:red"]:hover { background:rgba(180,69,59,.1); border-color:rgba(180,69,59,.42) }

                    /* ===== 按钮 ===== */
                    #homepage-config-form .btn.primary { padding:.62em 2.1em; font-size:.95em; border-radius:8px; border:1px solid color-mix(in srgb, var(--primary) 78%, #000);
                        background:linear-gradient(180deg, color-mix(in srgb, var(--primary) 88%, #fff), var(--primary));
                        box-shadow:0 1px 2px rgba(16,24,40,.16), inset 0 1px 0 rgba(255,255,255,.18);
                        transition:filter .18s,box-shadow .18s,transform .1s }
                    #homepage-config-form .btn.primary:hover { filter:brightness(1.07); box-shadow:0 5px 14px rgba(70,123,150,.3), inset 0 1px 0 rgba(255,255,255,.2) }
                    #homepage-config-form .btn:active { transform:scale(.985) }
                    #homepage-config-form hr { border:none; border-top:1px solid var(--line); margin:1.4em 0 }

                    /* 分区切换时内容轻微淡入，避免生硬跳变 */
                    @keyframes hpPaneIn { from { opacity:0; transform:translateY(5px) } to { opacity:1; transform:none } }
                    #homepage-config-form.hp-ready .section-card.is-on { animation:hpPaneIn .22s ease-out both; position:relative }
                    /* 卡片左上角一小段渐变书签条，让当前卡有标识感 */
                    #homepage-config-form.hp-ready .section-card.is-on::before { content:''; position:absolute; left:1.7em; top:0; width:44px; height:3px;
                        border-radius:0 0 4px 4px; background:linear-gradient(90deg, var(--primary), color-mix(in srgb, var(--primary) 25%, #fff)) }

                    /* ===== 底部常驻保存条（固定在详情页底部，不随内容滚动） ===== */
                    #homepage-config-form .hp-savebar { flex:0 0 auto; display:flex; align-items:center; gap:1em; padding:.85em 1.9em;
                        background:linear-gradient(180deg,#fafbfd,#f1f4f7); border-top:1px solid var(--divider); box-shadow:0 -6px 18px rgba(16,24,40,.06) }
                    #homepage-config-form .hp-savebar .tip { display:flex; align-items:center; gap:.5em; font-size:.86em; color:var(--gray) }
                    #homepage-config-form .hp-savebar .tip::before { content:''; width:7px; height:7px; border-radius:50%; flex-shrink:0;
                        background:color-mix(in srgb, var(--primary) 65%, #fff); box-shadow:0 0 0 3px color-mix(in srgb, var(--primary) 14%, transparent) }
                    #homepage-config-form .hp-savebar .btn.primary { margin-left:auto }

                    @media (max-width:900px) {
                        /* 窄屏放弃「锁视口 + 贴边」，退回容器内整页滚动 + 顶部横向分区条 */
                        #homepage-config-form .hp-layout { grid-template-columns:1fr; gap:12px; height:auto; min-height:0;
                            margin-left:0; margin-right:0; border:0; background:none }
                        #homepage-config-form .hp-side { flex-direction:row; flex-wrap:wrap; gap:5px; padding:.6em; overflow:visible; min-height:0;
                            background:var(--bg); border:1px solid var(--border); border-radius:10px }
                        #homepage-config-form .hp-side-g { width:100%; padding:.5em .3em .15em }
                        #homepage-config-form .hp-side a { padding:.4em .8em; border:1px solid var(--border) }
                        #homepage-config-form .hp-side a.active::before { display:none }
                        #homepage-config-form .hp-main { height:auto; overflow:visible; border:1px solid var(--border); border-radius:10px }
                        #homepage-config-form .hp-pane-head { padding:1.05em 1.15em .95em }
                        #homepage-config-form .hp-pane-body { overflow:visible; padding:1.1em 1.15em 1.3em }
                        #homepage-config-form .hp-savebar { padding:.85em 1.15em }
                    }
                    @media (max-width:768px) {
                        #homepage-config-form .grid-2 { grid-template-columns:1fr }
                    }
                    @media (max-width:640px) {
                        #homepage-config-form .section-card { grid-template-columns:1fr }
                        #homepage-config-form .section-card > * { grid-column:1/-1 }
                        #homepage-config-form .section-card > .typecho-label { text-align:left; padding:8px 0 2px; color:var(--text); font-size:.9em }
                    }
                    </style>

                    <div class="hp-layout">
                    <aside class="hp-side">
                        <div class="hp-side-g">基础信息</div>
                        <a href="#c-basic">基本信息</a>
                        <a href="#c-intro">个人介绍</a>
                        <a href="#c-avatar">头像与显示控制</a>
                        <div class="hp-side-g">首页内容</div>
                        <a href="#c-quote">语录与 API 设置</a>
                        <a href="#c-site">站点卡片</a>
                        <a href="#c-announce">公告管理</a>
                        <a href="#c-skill">技能管理</a>
                        <a href="#c-now">最近在做</a>
                        <div class="hp-side-g">外观与主题</div>
                        <a href="#c-layout">界面布局</a>
                        <a href="#c-skin">界面风格</a>
                        <a href="#c-bg">背景设置</a>
                        <a href="#c-wallpaper">动态壁纸</a>
                        <a href="#c-theme">主题与样式</a>
                        <div class="hp-side-g">数据管理</div>
                        <a href="#c-sidelink">左侧站点</a>
                        <a href="#c-album">相册管理</a>
                        <a href="#c-tools">工具箱</a>
                        <a href="#c-treasure">百宝箱</a>
                        <a href="#c-treasure-deco">百宝箱装饰</a>
                        <div class="hp-side-g">高级</div>
                        <a href="#c-adv">高级设置</a>
                    </aside>
                    <div class="hp-main">
                    <div class="hp-pane-head">
                        <h2 id="hp-pane-title">基本信息</h2>
                        <p id="hp-pane-sub">站点名称、个人介绍、头像</p>
                    </div>
                    <div class="hp-pane-body">

                    <div class="hp-group-head first" id="g-basic">
                        <span class="bar"></span>
                        <h2>基础信息</h2>
                        <span class="hint">站点名称、个人介绍、头像</span>
                    </div>

                    <div class="section-card" id="c-basic">
                    <h3>基本信息</h3>
                    <p class="description">站点名称、标题、问候语等</p>

                    <label class="typecho-label" for="siteName">站点名称</label>
                    <input type="text" id="siteName" name="siteName" class="text w-100"
                           value="<?php echo htmlspecialchars($config['siteName']); ?>">

                    <label class="typecho-label" for="greeting">问候语</label>
                    <input type="text" id="greeting" name="greeting" class="text w-100"
                           value="<?php echo htmlspecialchars($config['greeting']); ?>">
                    <p class="description">例如："你好，我是"</p>

                    <label class="typecho-label" for="ownerName">所有者名称</label>
                    <input type="text" id="ownerName" name="ownerName" class="text w-100"
                           value="<?php echo htmlspecialchars($config['ownerName']); ?>">

                    <label class="typecho-label" for="title">浏览器标题</label>
                    <input type="text" id="title" name="title" class="text w-100"
                           value="<?php echo htmlspecialchars($config['title']); ?>">

                    <label class="typecho-label" for="description">站点描述</label>
                    <input type="text" id="description" name="description" class="text w-100"
                           value="<?php echo htmlspecialchars($config['description']); ?>">

                    <label class="typecho-label">站点图标 favicon</label>
                    <input type="file" id="favicon_file" name="favicon_file"
                           accept=".ico,.png,.svg,image/x-icon,image/vnd.microsoft.icon,image/png,image/svg+xml"
                           style="margin-top:0.2em">
                    <?php
                    $favUrl = '';
                    foreach (['ico', 'png', 'svg'] as $ext) {
                        if (file_exists($dataDir . '/config/favicon.' . $ext)) {
                            $favUrl = 'data/config/favicon.' . $ext;
                            break;
                        }
                    }
                    if ($favUrl): ?>
                    <p class="description">
                        当前：<img src="<?php echo $favUrl; ?>" style="width:16px;height:16px;vertical-align:middle;border-radius:3px">
                        <?php echo basename($favUrl); ?>
                        —— 浏览器标签页左上角那个小图标。换完记得强刷（Ctrl+F5），浏览器会缓存它。
                    </p>
                    <?php else: ?>
                    <p class="description">还没有 favicon。上传一个 .ico / .png / .svg（建议 32×32 或 64×64）即可。</p>
                    <?php endif; ?>
                    </div>
                    <div class="section-card" id="c-intro">
                    <h3>个人介绍</h3>

                    <label class="typecho-label" for="intro1">介绍第一行</label>
                    <input type="text" id="intro1" name="intro1" class="text w-100"
                           value="<?php echo htmlspecialchars($config['intro1']); ?>">

                    <label class="typecho-label" for="intro2">介绍第二行</label>
                    <input type="text" id="intro2" name="intro2" class="text w-100"
                           value="<?php echo htmlspecialchars($config['intro2']); ?>">

                    <label class="typecho-label" for="homepageLocation">位置</label>
                    <input type="text" id="homepageLocation" name="homepageLocation" class="text w-100"
                           value="<?php echo htmlspecialchars($config['homepageLocation']); ?>">

                    <label class="typecho-label" for="homepageRole">角色/职位</label>
                    <input type="text" id="homepageRole" name="homepageRole" class="text w-100"
                           value="<?php echo htmlspecialchars($config['homepageRole']); ?>">

                    <label class="typecho-label" for="homepageTags">首页标签</label>
                    <input type="text" id="homepageTags" name="homepageTags" class="text w-100"
                           value="<?php echo htmlspecialchars($config['homepageTags']); ?>">
                    <p class="description">显示在首页左侧个人信息卡里的那排胶囊，用英文逗号分隔，例如：阅读,骑行,摄影</p>

                    <label class="typecho-label" for="homepageFooter">页脚文字</label>
                    <input type="text" id="homepageFooter" name="homepageFooter" class="text w-100"
                           value="<?php echo htmlspecialchars($config['homepageFooter']); ?>">
                    </div>
                    <div class="section-card" id="c-avatar">
                    <h3>头像与显示控制</h3>

                    <label class="typecho-label" for="avatarPath">头像路径（回退）</label>
                    <input type="text" id="avatarPath" name="avatarPath" class="text w-100"
                           value="<?php echo htmlspecialchars($config['avatarPath']); ?>">
                    <p class="description" style="margin-bottom:0.8em">当已上传头像文件时此路径不生效</p>

                    <label class="typecho-label">上传头像</label>
                    <input type="file" id="avatar_image" name="avatar_image" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif"
                           style="margin-top:0.2em" onchange="previewUpload(this,'avatarPreview')">
                    <div id="avatarPreview" style="margin-top:0.5em;display:none">
                        <img style="max-width:80px;max-height:80px;border-radius:50%;border:2px solid var(--border)">
                    </div>
                    <?php
                    $avatarDir = $dataDir . '/avatar';
                    $avatarUrl = '';
                    foreach (['png','jpg','jpeg','webp','svg','gif'] as $ext) {
                        if (file_exists($avatarDir . '/avatar.' . $ext)) {
                            $avatarUrl = 'data/avatar/avatar.' . $ext;
                            break;
                        }
                    }
                    if ($avatarUrl): ?>
                    <p class="description">当前：<img src="<?php echo $avatarUrl; ?>" style="width:24px;height:24px;border-radius:50%;vertical-align:middle"> 已上传头像</p>
                    <?php endif; ?>

                    <label class="typecho-label" style="margin-top:1em">上传头像框</label>
                    <input type="file" id="frame_image" name="frame_image" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif"
                           style="margin-top:0.2em" onchange="previewUpload(this,'framePreview')">
                    <div id="framePreview" style="margin-top:0.5em;display:none">
                        <img style="max-width:100px;max-height:80px;border:2px solid var(--border);border-radius:4px">
                    </div>
                    <?php
                    $frameUrl = '';
                    foreach (['png','jpg','jpeg','webp','svg','gif'] as $ext) {
                        if (file_exists($avatarDir . '/frame.' . $ext)) {
                            $frameUrl = 'data/avatar/frame.' . $ext;
                            break;
                        }
                    }
                    if ($frameUrl): ?>
                    <p class="description" style="display:flex;align-items:center;gap:.6em;flex-wrap:wrap">
                        <span>当前：<img src="<?php echo $frameUrl; ?>" style="width:24px;height:24px;vertical-align:middle"> 已上传头像框</span>
                        <label style="color:#d32f2f;font-size:0.92em;display:inline-flex;align-items:center;gap:.3em;cursor:pointer">
                            <input type="checkbox" name="del_frame" value="1"> 删除这个头像框
                        </label>
                    </p>
                    <p class="description">勾选「删除」后点最下方保存，头像框文件会被移除，首页立刻不再显示（不用再改名或改 HTML）。</p>
                    <?php else: ?>
                    <p class="description">尚未上传头像框。上传一张透明 PNG/SVG，叠在头像外层即可。</p>
                    <?php endif; ?>

                    <label class="typecho-label" for="showAvatar">显示头像</label>
                    <select id="showAvatar" name="showAvatar" class="text">
                        <?php foreach ($yesNo as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['showAvatar'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="typecho-label" for="showFrame">显示头像框</label>
                    <select id="showFrame" name="showFrame" class="text">
                        <?php foreach ($yesNo as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['showFrame'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">选「否」会隐藏头像框但保留文件；想彻底删掉文件用上面的「删除这个头像框」。</p>

                    <label class="typecho-label" for="showBilibili">显示 Bilibili 统计</label>
                    <select id="showBilibili" name="showBilibili" class="text">
                        <?php foreach ($yesNo as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['showBilibili'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="typecho-label" for="showSnake">显示贪吃蛇动画</label>
                    <select id="showSnake" name="showSnake" class="text">
                        <?php foreach ($yesNo as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['showSnake'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="typecho-label" for="snakeSpeed">贪吃蛇速度</label>
                    <input type="number" id="snakeSpeed" name="snakeSpeed" min="0.6" max="6" step="0.1" class="text w-20"
                           value="<?php echo htmlspecialchars($config['snakeSpeed']); ?>">
                    <p class="description">单位 px/帧（越大越快），范围 0.6~6。默认 2.4；觉得慢填 3，觉得快填 1.8，1.5 是初版速度。身体节距会自动换算，蛇不会被拉长。</p>

                    <label class="typecho-label" for="showQuotes">显示语录</label>
                    <select id="showQuotes" name="showQuotes" class="text">
                        <?php foreach ($yesNo as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['showQuotes'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="typecho-label" for="darkModeDefault">默认主题</label>
                    <select id="darkModeDefault" name="darkModeDefault" class="text">
                        <?php foreach ($themes as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['darkModeDefault'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>
                    </div>

                    <div class="hp-group-head" id="g-home">
                        <span class="bar"></span>
                        <h2>首页内容</h2>
                        <span class="hint">语录、站点卡片、公告、技能、最近在做</span>
                    </div>

                    <div class="section-card" id="c-quote">
                    <h3>语录与 API 设置</h3>

                    <label class="typecho-label" for="quotesFile">当前语录文件</label>
                    <select id="quotesFile" name="quotesFile" class="text">
                        <?php foreach ($quoteFiles as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['quotesFile'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label class="typecho-label" for="quotesSpeed">语录打字速度（毫秒/字）</label>
                    <input type="number" id="quotesSpeed" name="quotesSpeed" class="text w-20"
                           value="<?php echo htmlspecialchars($config['quotesSpeed']); ?>">

                    <label class="typecho-label" for="bilibiliMid">Bilibili UID</label>
                    <input type="text" id="bilibiliMid" name="bilibiliMid" class="text w-40"
                           value="<?php echo htmlspecialchars($config['bilibiliMid']); ?>">

                    <label class="typecho-label" for="githubCacheTtl">GitHub 缓存时间（秒）</label>
                    <input type="number" id="githubCacheTtl" name="githubCacheTtl" class="text w-20"
                           value="<?php echo htmlspecialchars($config['githubCacheTtl']); ?>">

                    <label class="typecho-label" for="githubToken">GitHub Token</label>
                    <input type="password" id="githubToken" name="githubToken" class="text w-100" autocomplete="off"
                           placeholder="<?php echo is_file($dataDir . '/github/token.txt') ? '已设置，输入新值覆盖' : '未设置，输入 GitHub Token'; ?>">
                    <p class="description">用于获取 GitHub 贡献图数据。输入新值会覆盖旧值，留空不修改</p>
                    </div>
                    <div class="section-card" id="c-site">
                    <h3>站点卡片</h3>
                    <p class="description">主页中间区域的四个站点入口</p>

                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="siteBlogName">博客名称</label>
                            <input type="text" id="siteBlogName" name="siteBlogName" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteBlogName']); ?>">
                            <label class="typecho-label" for="siteBlogDesc">描述</label>
                            <input type="text" id="siteBlogDesc" name="siteBlogDesc" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteBlogDesc']); ?>">
                            <label class="typecho-label" for="siteBlogLink">链接</label>
                            <input type="text" id="siteBlogLink" name="siteBlogLink" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteBlogLink']); ?>">
                        </div>
                        <div>
                            <label class="typecho-label" for="siteGalleryName">相册名称</label>
                            <input type="text" id="siteGalleryName" name="siteGalleryName" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteGalleryName']); ?>">
                            <label class="typecho-label" for="siteGalleryDesc">描述</label>
                            <input type="text" id="siteGalleryDesc" name="siteGalleryDesc" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteGalleryDesc']); ?>">
                            <label class="typecho-label" for="siteGalleryLink">链接</label>
                            <input type="text" id="siteGalleryLink" name="siteGalleryLink" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteGalleryLink']); ?>">
                        </div>
                        <div>
                            <label class="typecho-label" for="siteOpenName">开源名称</label>
                            <input type="text" id="siteOpenName" name="siteOpenName" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteOpenName']); ?>">
                            <label class="typecho-label" for="siteOpenDesc">描述</label>
                            <input type="text" id="siteOpenDesc" name="siteOpenDesc" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteOpenDesc']); ?>">
                            <label class="typecho-label" for="siteOpenLink">链接</label>
                            <input type="text" id="siteOpenLink" name="siteOpenLink" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteOpenLink']); ?>">
                        </div>
                        <div>
                            <label class="typecho-label" for="siteWikiName">百宝箱名称</label>
                            <input type="text" id="siteWikiName" name="siteWikiName" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteWikiName']); ?>">
                            <label class="typecho-label" for="siteWikiDesc">描述</label>
                            <input type="text" id="siteWikiDesc" name="siteWikiDesc" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteWikiDesc']); ?>">
                            <label class="typecho-label" for="siteWikiLink">链接</label>
                            <input type="text" id="siteWikiLink" name="siteWikiLink" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteWikiLink']); ?>">
                        </div>
                    </div>
                    </div>
                    <div class="section-card" id="c-announce">
                    <h3>公告管理</h3>
                    <p class="description">主页公告栏，支持 Markdown 格式</p>

                    <?php
                    $announceFile = $dataDir . '/announcements/announcements.json';
                    $announceItems = [];
                    if (file_exists($announceFile)) {
                        $announceItems = json_decode(file_get_contents($announceFile), true) ?: [];
                    }
                    ?>
                    <?php if (count($announceItems) > 0): ?>
                    <table class="crud-table">
                        <thead><tr><th>标题</th><th>更新日期</th><th>操作</th></tr></thead>
                        <tbody>
                        <?php foreach ($announceItems as $ai => $a): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($a['title'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($a['updatedAt'] ?? $a['createdAt'] ?? ''); ?></td>
                            <td>
                                <button type="button" class="btn btn-s" onclick="editAnnounce(<?php echo $ai; ?>)">✏️ 编辑</button>
                                <button type="button" class="btn btn-s" onclick="var nn=prompt('新标题','<?php echo htmlspecialchars(addslashes($a['title'] ?? '')); ?>');if(nn&&nn!='<?php echo htmlspecialchars(addslashes($a['title'] ?? '')); ?>'){var f=document.getElementById('homepage-config-form');var i1=document.createElement('input');i1.type='hidden';i1.name='rename_ann_idx';i1.value=<?php echo $ai; ?>;f.appendChild(i1);var i2=document.createElement('input');i2.type='hidden';i2.name='rename_ann_title';i2.value=nn;f.appendChild(i2);f.submit()}">✏️ 重命名</button>
                                <button type="button" class="btn btn-s" style="color:red" onclick="if(confirm('确定删除「<?php echo htmlspecialchars(addslashes($a['title'] ?? '')); ?>」吗？')){var f=document.getElementById('homepage-config-form');var i=document.createElement('input');i.type='hidden';i.name='delete_announcement';i.value=<?php echo $ai; ?>;f.appendChild(i);f.submit()}">🗑 删除</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p style="color:var(--gray);font-size:0.9em">暂无公告</p>
                    <?php endif; ?>

                    <hr style="margin:0.8em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">新增公告</h4>
                    <input type="hidden" name="add_announcement" value="1">
                    <label class="typecho-label">标题</label>
                    <input type="text" name="ann_title" class="text w-100" placeholder="公告标题">
                    <label class="typecho-label">内容（Markdown）</label>
                    <textarea name="ann_content" class="text w-100 mono" rows="6" placeholder="支持 Markdown 语法"></textarea>

                    <hr style="margin:0.8em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em" id="editAnnTitle">编辑公告</h4>
                    <div id="editAnnForm" style="display:none">
                        <input type="hidden" name="edit_announcement" id="editAnnIdx" value="-1">
                        <label class="typecho-label">标题</label>
                        <input type="text" name="edit_ann_title" id="editAnnTitleInput" class="text w-100">
                        <label class="typecho-label">内容（Markdown）</label>
                        <textarea name="edit_ann_content" id="editAnnContentInput" class="text w-100 mono" rows="6"></textarea>
                        <div style="margin-top:0.5em">
                            <button type="submit" class="btn primary" onclick="document.getElementById('homepage-config-form').submit()">保存修改</button>
                            <button type="button" class="btn" onclick="cancelEditAnn()" style="margin-left:0.5em">取消</button>
                        </div>
                    </div>
                    <script>
                    var _annData = <?php echo json_encode($announceItems, JSON_UNESCAPED_UNICODE); ?>;
                    function editAnnounce(idx) {
                        var d = _annData[idx];
                        if (!d) return;
                        document.getElementById('editAnnIdx').value = idx;
                        document.getElementById('editAnnTitleInput').value = d.title;
                        document.getElementById('editAnnContentInput').value = d.content;
                        document.getElementById('editAnnForm').style.display = 'block';
                        document.getElementById('editAnnTitle').textContent = '编辑公告：' + d.title;
                        document.getElementById('editAnnTitle').scrollIntoView({behavior:'smooth',block:'center'});
                    }
                    function cancelEditAnn() {
                        document.getElementById('editAnnIdx').value = -1;
                        document.getElementById('editAnnTitleInput').value = '';
                        document.getElementById('editAnnContentInput').value = '';
                        document.getElementById('editAnnForm').style.display = 'none';
                        document.getElementById('editAnnTitle').textContent = '编辑公告';
                    }
                    </script>
                    </div>
                    <div class="section-card" id="c-skill">
                    <h3>技能管理</h3>
                    <p class="description">主页技能展示区的单个图标，每个技能独立上传管理</p>

                    <?php
                    $skillsList = [];
                    if (file_exists($skillsFile)) $skillsList = json_decode(file_get_contents($skillsFile), true) ?: [];
                    ?>
                    <?php if (count($skillsList) > 0): ?>
                    <div class="hp-skill-grid" id="skillGrid">
                        <?php foreach ($skillsList as $s): ?>
                        <?php
                        $sName = trim($s['name']);
                        $sInitial = preg_match('/^./u', $sName, $mch) ? $mch[0] : '?';
                        ?>
                        <div class="hp-skill-card" draggable="true" data-id="<?php echo htmlspecialchars($s['id']); ?>">
                            <span class="hp-drag" title="拖动排序">⠿</span>
                            <span class="hp-skill-ico">
                                <?php if (!empty($s['icon'])): ?>
                                <img src="<?php echo htmlspecialchars($s['icon']); ?>" alt="">
                                <?php else: ?>
                                <b><?php echo htmlspecialchars($sInitial); ?></b>
                                <?php endif; ?>
                            </span>
                            <span class="hp-skill-name"><?php echo htmlspecialchars($s['name']); ?></span>
                            <input type="hidden" name="skill_ids[]" class="skill-id" value="<?php echo htmlspecialchars($s['id']); ?>">
                            <button type="button" class="hp-skill-del" draggable="false" onclick="if(confirm('确定删除「<?php echo htmlspecialchars(addslashes($s['name'])); ?>」吗？')){var f=document.getElementById('homepage-config-form');var i=document.createElement('input');i.type='hidden';i.name='delete_skill';i.value='<?php echo htmlspecialchars($s['id']); ?>';f.appendChild(i);f.submit()}">删除</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="skill_order" id="skillOrderInput" value="">
                    <p class="hp-skill-hint">拖动卡片调整顺序，改完点「保存排序」生效。</p>
                    <button type="button" class="btn btn-s" onclick="saveSkillOrder()">📋 保存排序</button>
                    <?php else: ?>
                    <p class="description">暂无技能，请在下方添加</p>
                    <?php endif; ?>

                    <hr style="margin:0.8em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">添加技能</h4>
                    <input type="hidden" name="add_skill" value="1">
                    <div style="display:flex;gap:1em;flex-wrap:wrap;align-items:flex-end">
                        <div style="flex:1;min-width:150px">
                            <label class="typecho-label">名称</label>
                            <input type="text" name="skill_name" class="text w-100" placeholder="如：JavaScript">
                        </div>
                        <div style="flex:1;min-width:150px">
                            <label class="typecho-label">图标文件</label>
                            <input type="file" name="skill_icon" accept=".svg,.png,.jpg,.jpeg,.webp,.gif" style="display:block;font-size:0.85em">
                        </div>
                    </div>

                    <script>
                    function saveSkillOrder() {
                        var ids = [];
                        document.querySelectorAll('#skillGrid .skill-id').forEach(function(el){ ids.push(el.value); });
                        document.getElementById('skillOrderInput').value = ids.join(',');
                        document.getElementById('homepage-config-form').submit();
                    }
                    /* 拖动排序：拖动后自动同步隐藏字段，点「保存排序」才真正落库 */
                    (function () {
                        var grid = document.getElementById('skillGrid');
                        if (!grid) return;
                        var dragging = null;
                        function sync() {
                            var ids = [];
                            grid.querySelectorAll('.skill-id').forEach(function (el) { ids.push(el.value); });
                            var inp = document.getElementById('skillOrderInput');
                            if (inp) inp.value = ids.join(',');
                        }
                        grid.addEventListener('dragstart', function (e) {
                            var card = e.target.closest ? e.target.closest('.hp-skill-card') : null;
                            if (!card) return;
                            dragging = card;
                            card.classList.add('dragging');
                            if (e.dataTransfer) {
                                e.dataTransfer.effectAllowed = 'move';
                                try { e.dataTransfer.setData('text/plain', card.getAttribute('data-id')); } catch (err) {}
                            }
                        });
                        grid.addEventListener('dragover', function (e) {
                            if (!dragging) return;
                            e.preventDefault();
                            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                            var card = e.target.closest ? e.target.closest('.hp-skill-card') : null;
                            if (!card || card === dragging) return;
                            var r = card.getBoundingClientRect();
                            grid.insertBefore(dragging, (e.clientX - r.left) > r.width / 2 ? card.nextSibling : card);
                        });
                        grid.addEventListener('dragend', function () {
                            if (dragging) dragging.classList.remove('dragging');
                            dragging = null;
                            sync();
                        });
                        grid.addEventListener('drop', function (e) { e.preventDefault(); });
                    })();
                    </script>
                    </div>

                    <div class="section-card" id="c-now">
                    <h3>「最近在做」状态条</h3>
                    <p class="description">首页右上角那条「在做 / 在写 / 在整理」。留空的行会自动跳过；全部留空则整条隐藏。</p>
                    <?php
                    $nowFile = $dataDir . '/now/now.json';
                    $nowRaw = is_file($nowFile) ? json_decode(@file_get_contents($nowFile), true) : null;
                    $nowItems = (is_array($nowRaw) && !empty($nowRaw['items']) && is_array($nowRaw['items'])) ? $nowRaw['items'] : [];
                    $nowUpdated = (is_array($nowRaw) && !empty($nowRaw['updated'])) ? (string) $nowRaw['updated'] : '';
                    ?>
                    <label class="typecho-label" for="now_updated">更新日期</label>
                    <input type="date" id="now_updated" name="now_updated" class="text w-20"
                           value="<?php echo htmlspecialchars($nowUpdated); ?>">

                    <?php for ($ni = 0; $ni < 6; $ni++):
                        $nl = isset($nowItems[$ni]['label']) ? (string) $nowItems[$ni]['label'] : '';
                        $nt = isset($nowItems[$ni]['text']) ? (string) $nowItems[$ni]['text'] : '';
                        // 第 5、6 行只在需要时显示，避免后台一上来就是一堆空框
                        $hideRow = ($ni >= 3 && $nl === '' && $nt === '');
                    ?>
                    <div class="hp-now-row"<?php echo $hideRow ? ' style="display:none"' : ''; ?>>
                        <label class="typecho-label">第 <?php echo $ni + 1; ?> 条</label>
                        <div style="display:flex;gap:.6em">
                            <input type="text" name="now_label_<?php echo $ni; ?>" class="text"
                                   style="flex:0 0 128px" placeholder="在做 / 在写"
                                   value="<?php echo htmlspecialchars($nl); ?>">
                            <input type="text" name="now_text_<?php echo $ni; ?>" class="text"
                                   style="flex:1 1 auto" placeholder="一句话描述，留空即不显示"
                                   value="<?php echo htmlspecialchars($nt); ?>">
                        </div>
                    </div>
                    <?php endfor; ?>
                    <p class="description">前 3 行一直显示；第 4~6 行填写后会自动出现，用于临时多加几条。</p>
                    </div>

                    <div class="hp-group-head" id="g-look">
                        <span class="bar"></span>
                        <h2>外观与主题</h2>
                        <span class="hint">界面布局、界面风格、背景、配色、字体</span>
                    </div>
                    <div class="section-card" id="c-layout">
                    <h3>界面布局</h3>
                    <p class="description">选择整站的<b>结构排布</b>。<b>布局与「界面风格」是两层独立的东西</b>：布局管排布 / 顺序 / 尺寸，风格管颜色 / 圆角 / 描边 / 阴影，两者互不覆盖，可以任意组合（4 风格 × 4 布局）。换成「原版」即完全回到改动前的结构。</p>

                    <div class="skin-grid">
                        <?php foreach ($layoutOptions as $lk => $lo): ?>
                        <label class="skin-card<?php echo $curLayout === $lk ? ' is-active' : ''; ?>">
                            <input type="radio" name="uiLayout" value="<?php echo $lk; ?>" <?php echo $curLayout === $lk ? 'checked' : ''; ?>>
                            <span class="skin-prev ly-prev">
                                <span class="skin-prev-bg">
                                    <span class="ly-wire ly-wire-<?php echo $lk; ?>"><?php for ($wi = 0; $wi < $lo['wire']; $wi++): ?><b></b><?php endfor; ?></span>
                                </span>
                            </span>
                            <span class="skin-info">
                                <b><?php echo $lo['name']; ?></b>
                                <em><?php echo $lo['desc']; ?></em>
                                <span class="skin-tags"><?php foreach ($lo['tags'] as $t): ?><i><?php echo $t; ?></i><?php endforeach; ?></span>
                            </span>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <p class="description" style="margin-top:.8em">
                        <button type="button" class="btn btn-s" onclick="var r=document.querySelector('#homepage-config-form input[name=uiLayout]:checked');window.open('../../../../?layout='+(r?r.value:'default'),'_blank');">在新窗口预览所选布局</button>
                        <span style="margin-left:.6em">预览链接带 <code>?layout=</code> 参数，只影响这一次浏览，不会改动已保存的设置。也可以和风格串起来看，例如 <code>?layout=gazette&amp;skin=paper</code>。</span>
                    </p>
                    <p class="description">提示：布局只作用于首页与相册 / 开源 / 百宝箱这几个页面；博客正文的阅读宽度保持不变，不受影响。</p>
                    </div>

                    <div class="section-card" id="c-skin">
                    <h3>界面风格</h3>
                    <p class="description">选择整套界面的视觉风格。每套风格自带一套推荐效果（毛玻璃 / 颗粒 / 圆角 / 阴影），下方「UI 效果」中留空的项即跟随所选风格。</p>

                    <label class="typecho-label">风格</label>
                    <div class="skin-grid">
                        <?php foreach ($skinOptions as $sk => $so): ?>
                        <label class="skin-card<?php echo $curSkin === $sk ? ' is-active' : ''; ?>">
                            <input type="radio" name="uiSkin" value="<?php echo $sk; ?>" <?php echo $curSkin === $sk ? 'checked' : ''; ?>>
                            <span class="skin-prev" style="border-radius:<?php echo $so['radius']; ?>">
                                <span class="skin-prev-bg" style="background:<?php echo $so['swatch'][0]; ?>">
                                    <span class="skin-prev-card" style="background:<?php echo $so['swatch'][1]; ?>;border-radius:<?php echo $so['radius']; ?>">
                                        <i style="background:<?php echo $so['swatch'][2]; ?>"></i>
                                    </span>
                                </span>
                            </span>
                            <span class="skin-info">
                                <b><?php echo $so['name']; ?></b>
                                <em><?php echo $so['desc']; ?></em>
                                <span class="skin-tags"><?php foreach ($so['tags'] as $t): ?><i><?php echo $t; ?></i><?php endforeach; ?></span>
                                <em style="color:var(--primary)">推荐：<?php echo $skinEffectHints[$sk]; ?></em>
                            </span>
                        </label>
                        <?php endforeach; ?>
                    </div>

                    <script>
                    /* 风格卡片的选中态：不依赖 CSS :has()，兼容更老的浏览器 */
                    (function () {
                        var form = document.getElementById('homepage-config-form');
                        if (!form) return;
                        var cards = [].slice.call(form.querySelectorAll('.skin-card'));
                        function sync() {
                            cards.forEach(function (c) {
                                var r = c.querySelector('input[type=radio]');
                                c.classList.toggle('is-active', !!(r && r.checked));
                            });
                        }
                        cards.forEach(function (c) {
                            var r = c.querySelector('input[type=radio]');
                            if (r) r.addEventListener('change', sync);
                            c.addEventListener('click', function () { setTimeout(sync, 0); });
                        });
                        sync();
                    })();
                    </script>

                    <p class="description" style="margin-top:.8em">
                        <button type="button" class="btn btn-s" onclick="var r=document.querySelector('#homepage-config-form input[name=uiSkin]:checked');window.open('../../../../?skin='+(r?r.value:'classic'),'_blank');">在新窗口预览所选风格</button>
                        <span style="margin-left:.6em">预览链接带 <code>?skin=</code> 参数，只影响这一次浏览，不会改动已保存的设置。</span>
                    </p>

                    <label class="typecho-label" style="margin-top:1.2em">UI 效果（留空 = 跟随所选风格）</label>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="glassOn">毛玻璃</label>
                            <select id="glassOn" name="glassOn" class="text w-100">
                                <option value="">跟随所选风格</option>
                                <option value="1" <?php echo $config['glassOn'] === '1' ? 'selected' : ''; ?>>开启</option>
                                <option value="0" <?php echo $config['glassOn'] === '0' ? 'selected' : ''; ?>>关闭</option>
                            </select>
                        </div>
                        <div>
                            <label class="typecho-label" for="grainOn">颗粒噪点</label>
                            <select id="grainOn" name="grainOn" class="text w-100">
                                <option value="">跟随所选风格</option>
                                <option value="1" <?php echo $config['grainOn'] === '1' ? 'selected' : ''; ?>>开启</option>
                                <option value="0" <?php echo $config['grainOn'] === '0' ? 'selected' : ''; ?>>关闭</option>
                            </select>
                        </div>
                        <div>
                            <label class="typecho-label" for="cardBorder">卡片描边</label>
                            <select id="cardBorder" name="cardBorder" class="text w-100">
                                <option value="">跟随所选风格</option>
                                <option value="none" <?php echo $config['cardBorder'] === 'none' ? 'selected' : ''; ?>>无描边</option>
                                <option value="hairline" <?php echo $config['cardBorder'] === 'hairline' ? 'selected' : ''; ?>>细描边（1px）</option>
                                <option value="solid" <?php echo $config['cardBorder'] === 'solid' ? 'selected' : ''; ?>>粗描边（2px）</option>
                            </select>
                        </div>
                        <div>
                            <label class="typecho-label" for="motionOn">界面动效</label>
                            <select id="motionOn" name="motionOn" class="text w-100">
                                <option value="">开启（默认）</option>
                                <option value="0" <?php echo $config['motionOn'] === '0' ? 'selected' : ''; ?>>关闭（无过渡动画）</option>
                            </select>
                        </div>
                    </div>

                    <p class="description">「动效」涵盖卡片入场、悬停位移、毛玻璃与风格切换的过渡；关闭后界面更「硬」，但不影响任何功能。</p>

                    <label class="typecho-label" style="margin-top:1.2em">强调色</label>
                    <select id="accentFollowSkin" name="accentFollowSkin" class="text w-100">
                        <option value="1" <?php echo $accentFollow ? 'selected' : ''; ?>>跟随所选风格（推荐）</option>
                        <option value="0" <?php echo !$accentFollow ? 'selected' : ''; ?>>使用自定义强调色（在下方「主题与样式」里设置）</option>
                    </select>
                    <p class="description">开启「跟随风格」时，各风格会使用自己设计的强调色（纸感=赭石、夜幕=青玉、粗野=橙红）；选「使用自定义」则固定用你设的那个颜色。</p>
                    </div>

                    <div class="section-card" id="c-bg">
                    <h3>背景设置</h3>
                    <label class="typecho-label">背景图片</label>
                    <input type="file" name="bg_image" accept="image/*" style="display:block;margin-bottom:0.5em">
                    <?php if (!empty($config['bgImage'])): ?>
                        <div style="margin-bottom:0.5em;display:flex;align-items:center;gap:1em">
                            <img src="<?php echo $config['bgImage']; ?>" style="max-width:180px;max-height:100px;border-radius:8px;object-fit:cover">
                            <label><input type="checkbox" name="clear_bg" value="1"> 清除背景图</label>
                        </div>
                    <?php endif; ?>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="bgSize">填充方式</label>
                            <select id="bgSize" name="bgSize" class="text w-100">
                                <option value="">默认（铺满）</option>
                                <option value="cover" <?php echo $config['bgSize'] === 'cover' ? 'selected' : ''; ?>>铺满（cover）</option>
                                <option value="contain" <?php echo $config['bgSize'] === 'contain' ? 'selected' : ''; ?>>完整显示（contain）</option>
                                <option value="100% 100%" <?php echo $config['bgSize'] === '100% 100%' ? 'selected' : ''; ?>>拉伸铺满</option>
                                <option value="auto" <?php echo $config['bgSize'] === 'auto' ? 'selected' : ''; ?>>原始大小（可平铺）</option>
                            </select>
                        </div>
                        <div>
                            <label class="typecho-label" for="bgPosition">对齐位置</label>
                            <select id="bgPosition" name="bgPosition" class="text w-100">
                                <option value="">默认（居中）</option>
                                <option value="center" <?php echo $config['bgPosition'] === 'center' ? 'selected' : ''; ?>>居中</option>
                                <option value="top" <?php echo $config['bgPosition'] === 'top' ? 'selected' : ''; ?>>顶部</option>
                                <option value="bottom" <?php echo $config['bgPosition'] === 'bottom' ? 'selected' : ''; ?>>底部</option>
                                <option value="left" <?php echo $config['bgPosition'] === 'left' ? 'selected' : ''; ?>>靠左</option>
                                <option value="right" <?php echo $config['bgPosition'] === 'right' ? 'selected' : ''; ?>>靠右</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="bgAttachment">滚动行为</label>
                            <select id="bgAttachment" name="bgAttachment" class="text w-100">
                                <option value="">默认（固定不动）</option>
                                <option value="fixed" <?php echo $config['bgAttachment'] === 'fixed' ? 'selected' : ''; ?>>固定（不随页面滚动）</option>
                                <option value="scroll" <?php echo $config['bgAttachment'] === 'scroll' ? 'selected' : ''; ?>>随页面滚动</option>
                            </select>
                        </div>
                        <div>
                            <label class="typecho-label" for="bgOverlayOpacity">遮罩不透明度 (0~1)</label>
                            <input type="text" id="bgOverlayOpacity" name="bgOverlayOpacity" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['bgOverlayOpacity']); ?>" placeholder="0.85">
                        </div>
                    </div>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="bgBlur">毛玻璃模糊强度 (px)</label>
                            <input type="number" id="bgBlur" name="bgBlur" min="0" max="50" step="1" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['bgBlur']); ?>" placeholder="留空 = 跟随风格">
                        </div>
                        <div>
                            <label class="typecho-label" for="itemBgAlpha">毛玻璃卡片透明度 (0~1)</label>
                            <input type="text" id="itemBgAlpha" name="itemBgAlpha" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['itemBgAlpha']); ?>" placeholder="留空 = 跟随风格">
                        </div>
                    </div>
                    <p class="description">背景图支持 jpg / png / webp / gif。模糊强度留空时使用所选风格的推荐值；是否启用毛玻璃请在「界面风格 → UI 效果」里单独控制。</p>

                    <hr style="margin:1em 0 0.8em">
                    <h4 style="margin:0 0 .3em 0;color:var(--primary);font-size:1em">动态壁纸毛玻璃遮罩</h4>
                    <p class="description" style="margin:0 0 .9em">暗色主题下给动态壁纸（黑洞）盖一层模糊 + 半透明底色，压掉背景高光，让正文浮出来。<strong>只对暗色生效</strong>，亮色主题不受影响；没开动态壁纸时此项无效果。</p>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="wpScrim">启用遮罩</label>
                            <select id="wpScrim" name="wpScrim" class="text w-100">
                                <option value="" <?php echo $config['wpScrim'] !== '1' ? 'selected' : ''; ?>>关闭（默认）</option>
                                <option value="1" <?php echo $config['wpScrim'] === '1' ? 'selected' : ''; ?>>开启</option>
                            </select>
                        </div>
                        <div>
                            <label class="typecho-label" for="wpScrimBlur">模糊程度 (px)</label>
                            <input type="number" id="wpScrimBlur" name="wpScrimBlur" min="0" max="60" step="1" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['wpScrimBlur']); ?>" placeholder="留空 = 18">
                        </div>
                    </div>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="wpScrimOpacity">遮罩浓度 (0 ~ 0.9)</label>
                            <input type="text" id="wpScrimOpacity" name="wpScrimOpacity" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['wpScrimOpacity']); ?>" placeholder="留空 = 0.35">
                            <p class="description" style="margin:.3em 0 0">数值越大背景越暗、正文越清楚，但壁纸也越不明显。太大（接近 0.9）等于把壁纸关掉。</p>
                        </div>
                        <div>
                            <label class="typecho-label" for="wpScrimScope">模糊作用范围</label>
                            <select id="wpScrimScope" name="wpScrimScope" class="text w-100">
                                <option value="" <?php echo $config['wpScrimScope'] !== 'all' ? 'selected' : ''; ?>>仅暗色（默认）</option>
                                <option value="all" <?php echo $config['wpScrimScope'] === 'all' ? 'selected' : ''; ?>>明暗都生效</option>
                            </select>
                            <p class="description" style="margin:.3em 0 0">亮色主题下壁纸一般比较淡，默认不压；换成自己的视频后觉得晃眼可以改成「明暗都生效」。</p>
                        </div>
                    </div>
                    </div>

                    <div class="section-card" id="c-wallpaper">
                    <h3>动态壁纸</h3>
                    <p class="description">首页背景的那层动态效果。默认使用站内自带的两套 WebGL 场景（暗色黑洞 / 亮色焦散）；也可以换成自己上传的视频或 HTML 页面，文件放在 <code>html/wallpapers/</code>，不用登录服务器。暗色和亮色可以各用一张，也可以共用一张。</p>

                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="wpSource">壁纸来源</label>
                            <select id="wpSource" name="wpSource" class="text w-100">
                                <option value="default" <?php echo $config['wpSource'] !== 'custom' ? 'selected' : ''; ?>>使用默认（内置动态场景）</option>
                                <option value="custom" <?php echo $config['wpSource'] === 'custom' ? 'selected' : ''; ?>>使用我上传的文件</option>
                            </select>
                            <p class="description" style="margin:.35em 0 0">选「默认」时下面三项不生效，随时可以来回切，原有场景设置不会丢。</p>
                        </div>
                        <div>
                            <label class="typecho-label" for="wpCustomType">文件类型</label>
                            <select id="wpCustomType" name="wpCustomType" class="text w-100">
                                <option value="video" <?php echo $config['wpCustomType'] !== 'html' ? 'selected' : ''; ?>>视频（mp4 / webm）</option>
                                <option value="html" <?php echo $config['wpCustomType'] === 'html' ? 'selected' : ''; ?>>HTML 页面</option>
                            </select>
                            <p class="description" style="margin:.35em 0 0">暗色和亮色两边的文件必须同一类型。</p>
                        </div>
                    </div>

                    <?php
                    /* 三个文件下拉（暗色 / 亮色 / 通用）只差字段名和空选项文案，
                       用一个闭包生成，省掉三段几乎一样的 HTML。 */
                    $wpCurType = $config['wpCustomType'] === 'html' ? 'html' : 'video';
                    $wpMatched = array_values(array_filter($wallpaperFiles, function ($w) use ($wpCurType) {
                        return $w['type'] === $wpCurType;
                    }));
                    $wpSel = function ($id, $cur, $emptyText) use ($wpMatched) {
                        // 老配置里可能没有这个键（null），先归一成字符串，
                        // 否则 null !== '' 成立，会多出一条「文件已不存在」的空选项
                        $cur = (string) $cur;
                        echo '<select id="' . $id . '" name="' . $id . '" class="text w-100">';
                        echo '<option value="">' . $emptyText . '</option>';
                        foreach ($wpMatched as $w) {
                            echo '<option value="' . htmlspecialchars($w['name']) . '"'
                                . ($cur === $w['name'] ? ' selected' : '') . '>'
                                . htmlspecialchars($w['name']) . '（' . round($w['size'] / 1048576, 2) . ' MB）</option>';
                        }
                        if ($cur !== '' && !in_array($cur, array_column($wpMatched, 'name'), true)) {
                            echo '<option value="' . htmlspecialchars($cur) . '" selected>'
                                . htmlspecialchars($cur) . '（文件已不存在）</option>';
                        }
                        echo '</select>';
                    };
                    ?>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="wpCustomFileDark">暗色模式用哪个</label>
                            <?php $wpSel('wpCustomFileDark', $config['wpCustomFileDark'], '— 不单独设置（用下面的通用文件）—'); ?>
                        </div>
                        <div>
                            <label class="typecho-label" for="wpCustomFileLight">亮色模式用哪个</label>
                            <?php $wpSel('wpCustomFileLight', $config['wpCustomFileLight'], '— 不单独设置（用下面的通用文件）—'); ?>
                        </div>
                    </div>

                    <div class="grid-2" style="margin-top:.2em">
                        <div>
                            <label class="typecho-label" for="wpCustomFile">通用文件（两边都留空时用它）</label>
                            <?php $wpSel('wpCustomFile', $config['wpCustomFile'], '— 不设置 —'); ?>
                            <p class="description" style="margin:.35em 0 0">想一张图明暗通用，只填这一项就够了；想让亮色淡一点、暗色浓一点，就把上面两项分别填上。列表按「文件类型」过滤，上传完会自动出现在这里，记得选中再点页面底部「保存设置」。</p>
                        </div>
                        <div></div>
                    </div>

                    <h4 style="margin:1.7em 0 .5em;color:var(--primary);font-size:1em">上传壁纸</h4>
                    <div class="hp-up">
                        <div class="hp-up-drop" id="wUpDrop">
                            <input type="file" id="wUpFile" accept=".mp4,.webm,.ogv,.ogg,.m4v,.html,.htm" style="display:none">
                            <div class="hp-up-ico">⬆</div>
                            <div class="hp-up-main">把文件拖到这里，或者
                                <button type="button" class="btn btn-s" onclick="document.getElementById('wUpFile').click()">选择文件</button>
                            </div>
                            <div class="hp-up-name" id="wUpName">还没有选择文件</div>
                            <div class="hp-up-tip">视频建议 1080p 以内、单个不超过 20MB（清晰度够，也不至于让手机加载半天）；HTML 请用单个文件或同目录带素材。真正的上限由服务器 upload_max_filesize / post_max_size 决定。</div>
                        </div>

                        <div class="hp-up-act">
                            <button type="button" class="btn primary" id="wUpBtn" onclick="hpUploadWallpaper()">上传</button>
                            <select id="wDelPick" class="text" style="width:auto;min-width:190px;max-width:260px">
                                <option value="">要删除哪个文件…</option>
                                <?php foreach ($wallpaperFiles as $w): ?>
                                    <option value="<?php echo htmlspecialchars($w['name']); ?>"><?php echo htmlspecialchars($w['name']); ?>（<?php echo round($w['size'] / 1048576, 2); ?> MB）</option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-s" id="wDelBtn" onclick="hpDeleteWallpaper()">删除</button>
                            <span class="hp-up-state" id="wUpState"></span>
                        </div>

                        <div class="hp-up-progress" id="wUpWrap"><div class="hp-up-bar" id="wUpBar"></div></div>
                        <div class="hp-up-result" id="wUpResult"></div>
                    </div>
                    <p class="description" style="margin:.7em 0 0">已上传 <strong><?php echo count($wallpaperFiles); ?></strong> 个文件。删除是直接从 <code>html/wallpapers/</code> 里移除，不能恢复；正在使用的文件删掉后，首页会自动退回默认场景。</p>

                    <script>
                    /* 壁纸上传 / 删除。与工具包同一套路：XHR POST 到当前页 URL
                       （token 按 URL 生成，换地址会 403），用 hp_upload_wallpaper /
                       hp_del_wallpaper 认领。 */
                    (function () {
                        var file = null;
                        var drop = document.getElementById('wUpDrop');
                        var input = document.getElementById('wUpFile');
                        var nameEl = document.getElementById('wUpName');
                        var btn = document.getElementById('wUpBtn');
                        var delBtn = document.getElementById('wDelBtn');
                        var wrap = document.getElementById('wUpWrap');
                        var bar = document.getElementById('wUpBar');
                        var stateEl = document.getElementById('wUpState');
                        var resEl = document.getElementById('wUpResult');
                        var typeSel = document.getElementById('wpCustomType');
                        var delPick = document.getElementById('wDelPick');
                        /* 三个文件下拉：暗色 / 亮色 / 通用。上传后三个都要能选到新文件。 */
                        var fileSels = ['wpCustomFileDark', 'wpCustomFileLight', 'wpCustomFile']
                            .map(function (id) { return document.getElementById(id); })
                            .filter(Boolean);
                        if (!drop || !input) return;

                        function fmtSize(n) {
                            if (n < 1024) return n + ' B';
                            if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
                            return (n / 1048576).toFixed(2) + ' MB';
                        }
                        function esc(s) {
                            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                            });
                        }
                        function okVideo(name) { return /\.(mp4|webm|ogv|ogg|m4v)$/i.test(name); }
                        function okHtml(name) { return /\.(html?|htm)$/i.test(name); }

                        function pick(f) {
                            if (!f) return;
                            if (!okVideo(f.name) && !okHtml(f.name)) {
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '只接受 mp4 / webm / ogv / m4v 视频，或 html / htm 页面。';
                                return;
                            }
                            file = f;
                            nameEl.textContent = f.name + '（' + fmtSize(f.size) + '）';
                            nameEl.className = 'hp-up-name has';
                            resEl.className = 'hp-up-result';
                            resEl.innerHTML = '';
                        }

                        input.addEventListener('change', function () { pick(input.files && input.files[0]); });
                        drop.addEventListener('click', function (e) {
                            if (e.target.tagName !== 'BUTTON' && e.target.tagName !== 'INPUT') input.click();
                        });
                        ['dragenter', 'dragover'].forEach(function (ev) {
                            drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
                        });
                        ['dragleave', 'drop'].forEach(function (ev) {
                            drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
                        });
                        drop.addEventListener('drop', function (e) {
                            var dt = e.dataTransfer;
                            if (dt && dt.files && dt.files.length) pick(dt.files[0]);
                        });

                        function token() {
                            var t = document.querySelector('#homepage-config-form input[name="_"]');
                            return t ? t.value : '';
                        }

                        window.hpUploadWallpaper = function () {
                            if (!file) {
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '先选一个文件。';
                                return;
                            }
                            var fd = new FormData();
                            fd.append('_', token());
                            fd.append('hp_upload_wallpaper', '1');
                            fd.append('wp_file', file, file.name);

                            btn.disabled = true; delBtn.disabled = true;
                            wrap.className = 'hp-up-progress on';
                            bar.style.width = '0%';
                            stateEl.textContent = '正在上传…';
                            resEl.className = 'hp-up-result';
                            resEl.innerHTML = '';

                            var xhr = new XMLHttpRequest();
                            xhr.open('POST', window.location.href, true);
                            xhr.upload.onprogress = function (e) {
                                if (!e.lengthComputable) return;
                                var p = Math.round(e.loaded / e.total * 100);
                                bar.style.width = p + '%';
                                stateEl.textContent = '正在上传… ' + p + '%（' + fmtSize(e.loaded) + ' / ' + fmtSize(e.total) + '）';
                            };
                            xhr.onload = function () {
                                btn.disabled = false; delBtn.disabled = false;
                                wrap.className = 'hp-up-progress';
                                stateEl.textContent = '';
                                var d = null;
                                try { d = JSON.parse(xhr.responseText); } catch (err) {}
                                if (!d) {
                                    resEl.className = 'hp-up-result err';
                                    resEl.innerHTML = '服务器没有返回 JSON（HTTP ' + xhr.status + '）。多半是文件超过了 post_max_size，或上传被中断。';
                                    return;
                                }
                                if (!d.ok) {
                                    resEl.className = 'hp-up-result err';
                                    resEl.innerHTML = esc(d.msg || '上传失败');
                                    return;
                                }
                                resEl.className = 'hp-up-result ok';
                                var label = (d.type === 'html') ? 'html' : 'video';
                                resEl.innerHTML = esc(d.msg) + '。已加进上面的下拉，选好位置后点页面底部「保存设置」生效。';
                                /* 三个下拉都补一份；只有第一次配置（三个都还空着）才顺手选中「通用文件」，
                                   已经在用自定义壁纸的就不去动人家的选择。 */
                                if (d.file) {
                                    if (typeSel) typeSel.value = label;
                                    var anyPicked = fileSels.some(function (s) { return !!s.value; });
                                    fileSels.forEach(function (s) {
                                        var opt = document.createElement('option');
                                        opt.value = d.file;
                                        opt.textContent = d.file + '（' + fmtSize(d.size || 0) + '）';
                                        s.appendChild(opt);
                                    });
                                    if (!anyPicked) {
                                        var general = document.getElementById('wpCustomFile');
                                        if (general) general.value = d.file;
                                    }
                                    // 删除下拉同步补一条
                                    if (delPick) {
                                        var dop = document.createElement('option');
                                        dop.value = d.file;
                                        dop.textContent = d.file + '（' + fmtSize(d.size || 0) + '）';
                                        delPick.appendChild(dop);
                                    }
                                }
                                file = null; input.value = '';
                                nameEl.textContent = '还没有选择文件';
                                nameEl.className = 'hp-up-name';
                            };
                            xhr.onerror = function () {
                                btn.disabled = false; delBtn.disabled = false;
                                wrap.className = 'hp-up-progress';
                                stateEl.textContent = '';
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '网络中断，上传没完成。文件大的话重试一次，或者先用工具压缩。';
                            };
                            xhr.send(fd);
                        };

                        window.hpDeleteWallpaper = function () {
                            var name = delPick ? delPick.value : '';
                            if (!name) {
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '先在「要删除哪个文件…」里选中要删的文件。';
                                return;
                            }
                            if (!window.confirm('确定删除 html/wallpapers/' + name + '？删了就找不回来了。')) return;

                            var fd = new FormData();
                            fd.append('_', token());
                            fd.append('hp_del_wallpaper', '1');
                            fd.append('wp_del_file', name);

                            delBtn.disabled = true;
                            var xhr = new XMLHttpRequest();
                            xhr.open('POST', window.location.href, true);
                            xhr.onload = function () {
                                delBtn.disabled = false;
                                var d = null;
                                try { d = JSON.parse(xhr.responseText); } catch (err) {}
                                if (!d) {
                                    resEl.className = 'hp-up-result err';
                                    resEl.innerHTML = '服务器没有返回 JSON（HTTP ' + xhr.status + '）。';
                                    return;
                                }
                                if (!d.ok) {
                                    resEl.className = 'hp-up-result err';
                                    resEl.innerHTML = esc(d.msg || '删除失败');
                                    return;
                                }
                                resEl.className = 'hp-up-result ok';
                                resEl.innerHTML = esc(d.msg) + '。下拉里已经去掉它，被它占着的选项会自动回空，记得保存设置。';
                                /* 按 value 逐项比对删除：文件名的字符集是 [A-Za-z0-9._-]，
                                   但拼 querySelector 容易在奇怪名字上翻车，遍历最稳。 */
                                var dropOption = function (sel) {
                                    if (!sel) return;
                                    var hit = false;
                                    for (var i = sel.options.length - 1; i >= 0; i--) {
                                        if (sel.options[i].value === name) {
                                            sel.remove(i);
                                            hit = true;
                                        }
                                    }
                                    if (hit && sel.value === name) sel.value = '';
                                };
                                fileSels.forEach(dropOption);
                                dropOption(delPick);
                            };
                            xhr.onerror = function () {
                                delBtn.disabled = false;
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '网络中断，删除没完成。';
                            };
                            xhr.send(fd);
                        };
                    })();
                    </script>
                    </div>

                    <div class="section-card" id="c-theme">
                    <h3>主题与样式</h3>
                    <p class="description">微调全站配色与样式。<strong>颜色留空 = 使用所选风格的配色</strong>（见上方「界面风格」）；一旦填了值，就以你填的为准。所有设置同时作用于主页、相册、开源、百宝箱、博客与登录页。</p>

                    <label class="typecho-label">主题色（强调色 / 渐变）</label>
                    <p class="description" style="margin:0 0 .4em">仅在「界面风格 → 强调色」选择「使用自定义强调色」时生效；选「跟随所选风格」时由风格自带配色决定。</p>
                    <div style="display:flex;gap:1.2em;align-items:center;flex-wrap:wrap">
                        <span style="display:inline-flex;align-items:center;gap:6px">
                            <input type="color" id="themeColor" name="themeColor" value="<?php echo empty($config['themeColor']) ? '#c07050' : htmlspecialchars($config['themeColor']); ?>" style="width:56px;height:34px;padding:2px;cursor:pointer">
                            <span style="color:var(--gray);font-size:.88em">亮色</span>
                        </span>
                        <span style="display:inline-flex;align-items:center;gap:6px">
                            <input type="color" id="themeColorDark" name="themeColorDark" value="<?php echo empty($config['themeColorDark']) ? '#e8855e' : htmlspecialchars($config['themeColorDark']); ?>" style="width:56px;height:34px;padding:2px;cursor:pointer">
                            <span style="color:var(--gray);font-size:.88em">暗色</span>
                        </span>
                        <button type="button" class="btn btn-s" onclick="resetThemeColors()">恢复默认配色</button>
                    </div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:.7em">
                        <?php foreach (['#c07050', '#a855f7', '#6366f1', '#3b82f6', '#14b8a6', '#22c55e', '#eab308', '#ef4444', '#ec4899', '#6b7280'] as $pc): ?>
                        <button type="button" title="<?php echo $pc; ?>"
                                onclick="document.getElementById('themeColor').value='<?php echo $pc; ?>';document.getElementById('themeColorDark').value='<?php echo $pc; ?>'"
                                style="width:26px;height:26px;border-radius:50%;border:2px solid var(--border);background:<?php echo $pc; ?>;cursor:pointer;padding:0"></button>
                        <?php endforeach; ?>
                    </div>

                    <label class="typecho-label">明暗两套颜色（留空 = 默认）</label>
                    <?php
                    $colorPairs = [
                        ['页面底色',    'bgColorLight',      '#f5f5f0', 'bgColorDark',      '#121212'],
                        ['卡片背景',    'itemBgLight',       '#ffffff', 'itemBgDark',       '#1e1e1e'],
                        ['悬停/边框色', 'itemHoverLight',    '#f0ece8', 'itemHoverDark',    '#2a2a2a'],
                        ['正文颜色',    'textColorLight',    '#222222', 'textColorDark',    '#ececec'],
                        ['卡片正文色',  'itemTextLight',     '#666666', 'itemTextDark',     '#999999'],
                        ['辅助文字色',  'footerColorLight',  '#888888', 'footerColorDark',  '#666666'],
                        ['区块标题色',  'sectionTitleLight', '#000000', 'sectionTitleDark', '#e0e0e0'],
                    ];
                    ?>
                    <table style="width:100%;border-collapse:collapse;font-size:.9em;margin-top:.3em">
                        <thead>
                            <tr>
                                <th style="text-align:left;padding:4px 8px 4px 0;color:var(--gray);font-weight:600">项目</th>
                                <th style="text-align:left;padding:4px 8px;color:var(--gray);font-weight:600">亮色</th>
                                <th style="text-align:left;padding:4px 0;color:var(--gray);font-weight:600">暗色</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($colorPairs as $cp): ?>
                            <tr style="border-top:1px solid var(--border)">
                                <td style="padding:5px 8px 5px 0;white-space:nowrap"><?php echo $cp[0]; ?></td>
                                <td style="padding:5px 8px">
                                    <input type="color" value="<?php echo htmlspecialchars($config[$cp[1]] ?: $cp[2]); ?>" oninput="document.getElementById('<?php echo $cp[1]; ?>').value=this.value" style="width:38px;height:28px;padding:1px;cursor:pointer;vertical-align:middle">
                                    <input type="text" id="<?php echo $cp[1]; ?>" name="<?php echo $cp[1]; ?>" value="<?php echo htmlspecialchars($config[$cp[1]]); ?>" placeholder="<?php echo $cp[2]; ?>" class="text" style="width:104px;margin-left:6px;vertical-align:middle;font-size:.9em">
                                </td>
                                <td style="padding:5px 0">
                                    <input type="color" value="<?php echo htmlspecialchars($config[$cp[3]] ?: $cp[4]); ?>" oninput="document.getElementById('<?php echo $cp[3]; ?>').value=this.value" style="width:38px;height:28px;padding:1px;cursor:pointer;vertical-align:middle">
                                    <input type="text" id="<?php echo $cp[3]; ?>" name="<?php echo $cp[3]; ?>" value="<?php echo htmlspecialchars($config[$cp[3]]); ?>" placeholder="<?php echo $cp[4]; ?>" class="text" style="width:104px;margin-left:6px;vertical-align:middle;font-size:.9em">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="cardRadius">卡片圆角 (px)</label>
                            <input type="number" id="cardRadius" name="cardRadius" min="0" max="30" step="1" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['cardRadius']); ?>" placeholder="留空 = 跟随风格">
                        </div>
                        <div>
                            <label class="typecho-label" for="cardShadow">卡片阴影</label>
                            <select id="cardShadow" name="cardShadow" class="text w-100">
                                <option value="">跟随所选风格</option>
                                <option value="soft" <?php echo $config['cardShadow'] === 'soft' ? 'selected' : ''; ?>>轻</option>
                                <option value="medium" <?php echo $config['cardShadow'] === 'medium' ? 'selected' : ''; ?>>中</option>
                                <option value="strong" <?php echo $config['cardShadow'] === 'strong' ? 'selected' : ''; ?>>重</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="contentWidth">内容区最大宽度 (px)</label>
                            <input type="number" id="contentWidth" name="contentWidth" min="800" max="2000" step="10" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['contentWidth']); ?>" placeholder="留空 = 默认 1200">
                        </div>
                        <div>
                            <label class="typecho-label" for="baseFontSize">基础字号 (px)</label>
                            <input type="number" id="baseFontSize" name="baseFontSize" min="12" max="22" step="1" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['baseFontSize']); ?>" placeholder="留空 = 默认 16">
                        </div>
                    </div>
                    <label class="typecho-label" for="fontFamily">字体</label>
                    <select id="fontFamily" name="fontFamily" class="text w-100">
                        <option value="">默认（Ubuntu + 微软雅黑）</option>
                        <option value="system" <?php echo $config['fontFamily'] === 'system' ? 'selected' : ''; ?>>系统默认</option>
                        <option value="hei" <?php echo $config['fontFamily'] === 'hei' ? 'selected' : ''; ?>>黑体 / 思源黑体</option>
                        <option value="kai" <?php echo $config['fontFamily'] === 'kai' ? 'selected' : ''; ?>>楷体</option>
                        <option value="serif" <?php echo $config['fontFamily'] === 'serif' ? 'selected' : ''; ?>>衬线（宋体 / Georgia）</option>
                        <option value="mono" <?php echo $config['fontFamily'] === 'mono' ? 'selected' : ''; ?>>等宽</option>
                    </select>

                    <script>
                    function resetThemeColors() {
                        document.getElementById('themeColor').value = '#c07050';
                        document.getElementById('themeColorDark').value = '#e8855e';
                        ['bgColorLight', 'bgColorDark', 'itemBgLight', 'itemBgDark', 'itemHoverLight', 'itemHoverDark', 'textColorLight', 'textColorDark', 'itemTextLight', 'itemTextDark', 'footerColorLight', 'footerColorDark', 'sectionTitleLight', 'sectionTitleDark'].forEach(function (id) {
                            var el = document.getElementById(id);
                            if (el) el.value = '';
                        });
                    }
                    </script>
                    </div>
                    <input type="hidden" name="delete_site" id="deleteSiteInput" value="">

                    <div class="hp-group-head" id="g-data">
                        <span class="bar"></span>
                        <h2>数据管理</h2>
                        <span class="hint">左侧站点、相册、工具箱、百宝箱</span>
                    </div>

                    <div class="section-card" id="c-sidelink">
                    <h3>左侧站点</h3>
                    <p class="description">主页左侧栏的快捷站点链接，由 <code>data/sites/</code> 管理</p>

                    <?php if (count($sidebarSites) > 0): ?>
                    <table class="typecho-table" style="margin-top:0.8em;font-size:0.92em">
                        <thead>
                            <tr>
                                <th style="padding:0.4em 0.6em">名称</th>
                                <th style="padding:0.4em 0.6em">链接</th>
                                <th style="padding:0.4em 0.6em">标识</th>
                                <th style="padding:0.4em 0.6em;width:80px">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sidebarSites as $ss): ?>
                            <tr>
                                <td style="padding:0.4em 0.6em"><?php echo htmlspecialchars($ss['name']); ?></td>
                                <td style="padding:0.4em 0.6em"><code><?php echo htmlspecialchars($ss['url']); ?></code></td>
                                <td style="padding:0.4em 0.6em"><code><?php echo $ss['slug']; ?></code></td>
                                <td style="padding:0.4em 0.6em">
                                    <button type="button" class="btn btn-s"
                                            style="border:1px solid #d32f2f;color:#d32f2f;background:none;cursor:pointer;padding:0.2em 0.6em;border-radius:3px;font-size:0.85em"
                                            onclick="if(confirm('确定删除「<?php echo htmlspecialchars($ss['name']); ?>」吗？')){document.getElementById('deleteSiteInput').value='<?php echo $ss['slug']; ?>';document.getElementById('homepage-config-form').submit()}">删除</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <p class="description" style="margin-top:0.5em">暂无站点</p>
                    <?php endif; ?>

                    <hr style="margin:0.8em 0">
                    <label class="typecho-label" for="new_site_name">新增站点名称</label>
                    <input type="text" id="new_site_name" name="new_site_name" class="text w-60"
                           placeholder="例如：Bilibili">
                    <label class="typecho-label" for="new_site_url">新增站点链接</label>
                    <input type="text" id="new_site_url" name="new_site_url" class="text w-100"
                           placeholder="例如：https://space.bilibili.com/123456">
                    <label class="typecho-label">图标文件</label>
                    <input type="file" id="new_site_icon" name="new_site_icon" accept="image/png,image/svg+xml,image/x-icon,image/jpeg,image/webp"
                            style="margin-top:0.2em" onchange="previewUpload(this,'siteIconPreview')">
                    <div id="siteIconPreview" style="margin-top:0.5em;display:none">
                        <img style="max-width:64px;max-height:64px;border-radius:6px;border:1px solid var(--border)">
                    </div>
                    <p class="description">支持 PNG、SVG、ICO、JPG、WebP 格式。填写名称和链接后保存即可</p>
                    </div>

                    <div class="section-card" id="c-album">
                    <h3>相册管理</h3>
                    <p class="description">主页相册页的图片集，由 <code>data/gallery/</code> 管理</p>

                    <?php if (count($albums) > 0): ?>
                    <table class="typecho-table" style="margin-top:0.8em;font-size:0.92em">
                        <thead>
                            <tr>
                                <th style="padding:0.4em 0.6em">名称</th>
                                <th style="padding:0.4em 0.6em">日期</th>
                                <th style="padding:0.4em 0.6em">图片数</th>
                                <th style="padding:0.4em 0.6em;width:120px">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($albums as $a): ?>
                            <tr>
                                <td style="padding:0.4em 0.6em"><?php echo htmlspecialchars($a['name']); ?></td>
                                <td style="padding:0.4em 0.6em"><?php echo htmlspecialchars($a['date']); ?></td>
                                <td style="padding:0.4em 0.6em"><?php echo $a['images']; ?> 张</td>
                                <td style="padding:0.4em 0.6em">
                                    <button type="button" class="btn btn-s"
                                            style="border:1px solid var(--border);color:var(--text);background:none;cursor:pointer;padding:0.2em 0.6em;border-radius:3px;font-size:0.85em"
                                            onclick="var s=document.getElementById('editAlbumSlug');s.value='<?php echo $a['slug']; ?>';s.options[s.selectedIndex=Array.from(s.options).findIndex(function(o){return o.value==='<?php echo $a['slug']; ?>'})];document.getElementById('editAlbumDesc').value='<?php echo htmlspecialchars(addslashes($a['desc'])); ?>';document.getElementById('editAlbumDate').value='<?php echo $a['date']; ?>';document.getElementById('editAlbumSection').scrollIntoView({behavior:'smooth'})">编辑</button>
                                    <button type="button" class="btn btn-s"
                                            style="border:1px solid #d32f2f;color:#d32f2f;background:none;cursor:pointer;padding:0.2em 0.6em;border-radius:3px;font-size:0.85em"
                                            onclick="if(confirm('确定删除相册「<?php echo htmlspecialchars($a['name']); ?>」吗？')){document.getElementById('deleteAlbumInput').value='<?php echo $a['slug']; ?>';document.getElementById('homepage-config-form').submit()}">删除</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                    <input type="hidden" name="delete_album" id="deleteAlbumInput" value="">

                    <hr style="margin:0.8em 0">

                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">新建相册</h4>
                    <label class="typecho-label" for="new_album_name">名称</label>
                    <input type="text" id="new_album_name" name="new_album_name" class="text w-60"
                           placeholder="例如：云南行">
                    <label class="typecho-label" for="new_album_date">日期</label>
                    <input type="month" id="new_album_date" name="new_album_date" class="text w-30"
                           value="<?php echo date('Y-m'); ?>">
                    <label class="typecho-label" for="new_album_desc">简介</label>
                    <input type="text" id="new_album_desc" name="new_album_desc" class="text w-100"
                           placeholder="例如：七月的大理和丽江">

                    <hr style="margin:1.2em 0" id="editAlbumSection">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">编辑相册</h4>
                    <label class="typecho-label" for="editAlbumSlug">选择相册</label>
                    <select id="editAlbumSlug" name="edit_album_slug" class="text w-60"
                            onchange="var idx=this.selectedIndex;if(idx>0){document.getElementById('editAlbumDate').value=this.options[idx].getAttribute('data-date');document.getElementById('editAlbumDesc').value=this.options[idx].getAttribute('data-desc')}">
                        <option value="">— 选择 —</option>
                        <?php foreach ($albums as $a): ?>
                        <option value="<?php echo $a['slug']; ?>" data-date="<?php echo $a['date']; ?>" data-desc="<?php echo htmlspecialchars(addslashes($a['desc'])); ?>"><?php echo htmlspecialchars($a['name']); ?> (<?php echo $a['date']; ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <label class="typecho-label" for="editAlbumDate">日期</label>
                    <input type="month" id="editAlbumDate" name="edit_album_date" class="text w-30" value="">
                    <label class="typecho-label" for="editAlbumDesc">简介</label>
                    <input type="text" id="editAlbumDesc" name="edit_album_desc" class="text w-100" value="" placeholder="修改简介">

                    <hr style="margin:1.2em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">上传照片到相册</h4>
                    <label class="typecho-label" for="upload_album_slug">选择相册</label>
                    <select id="upload_album_slug" name="upload_album_slug" class="text w-60">
                        <option value="">— 选择 —</option>
                        <?php foreach ($albums as $a): ?>
                        <option value="<?php echo $a['slug']; ?>"><?php echo htmlspecialchars($a['name']); ?> (<?php echo $a['date']; ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <label class="typecho-label">选择照片</label>
                    <input type="file" id="album_images" name="album_images[]" multiple accept="image/jpeg,image/png,image/webp,image/gif"
                           style="margin-top:0.2em">
                    <p class="description">可多选，保存后自动添加到所选相册</p>

                    <!-- 删除照片：JS 切换，按 mtime 排序 -->
                    <?php
                    $deletePhotoData = [];
                    $siteUrl = \Typecho\Common::url('', $options->siteUrl);
                    foreach ($albums as $a) {
                        $slug = $a['slug'];
                        $items = [];
                        for ($i = 0; $i < count($a['files']); $i++) {
                            $items[] = [
                                'name'  => $a['files'][$i],
                                'mtime' => $a['mtimes'][$i],
                            ];
                        }
                        $deletePhotoData[$slug] = [
                            'name'    => $a['name'],
                            'items'   => $items,
                            'baseUrl' => $siteUrl . 'data/gallery/' . $slug . '/',
                        ];
                    }
                    ?>
                    <hr style="margin:1.2em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">删除照片</h4>
                    <p class="description">点击相册名称查看照片，勾选后保存删除</p>
                    <input type="hidden" name="delete_photo_album" id="deletePhotoAlbumInput" value="">
                    <div id="galleryFilters" style="display:flex;flex-wrap:wrap;gap:0.5em;align-items:center;margin:0.6em 0"></div>
                    <div id="galleryPhotoArea" style="margin-top:0.8em;min-height:3em">
                        <p class="description">点击上方相册名称查看照片</p>
                    </div>

                    <style>
                    .gflt{display:inline-block;padding:0.3em 0.9em;border-radius:4px;cursor:pointer;font-size:1em;line-height:1.5;border:1.5px solid var(--border);background:transparent;color:var(--text);transition:all .15s}
                    .gflt:hover{border-color:var(--primary);color:var(--primary)}
                    .gflt-a{border-color:var(--primary);color:var(--primary);font-weight:700;border-bottom-width:3px}
                    .gflt-sort{display:inline-flex;align-items:center;gap:0.3em;padding:0.3em 0.7em;border-radius:4px;cursor:pointer;font-size:0.88em;border:1px dashed var(--border);background:transparent;color:var(--text);margin-left:0.5em;transition:all .15s}
                    .gflt-sort:hover{border-color:var(--primary);color:var(--primary)}
                    .gpg{display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:0.5em}
                    .gpca{display:flex;flex-direction:column;align-items:center;gap:0.3em;cursor:pointer;background:color-mix(in srgb, var(--primary) 4%, var(--bg));border:1px solid var(--border);border-radius:6px;padding:0.5em;text-align:center;font-size:0.82em;transition:border-color .15s}
                    .gpca:hover{border-color:var(--primary)}
                    .gpca input[type=checkbox]{margin-bottom:0.2em}
                    .gpca img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:4px}
                    .gpca span{word-break:break-all;line-height:1.3;color:var(--text);max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
                    </style>

                    <script>
                    var deletePhotoData = <?php echo json_encode($deletePhotoData, JSON_UNESCAPED_UNICODE); ?>;
                    var currentDeleteAlbum = '';
                    var sortAsc = false;

                    function renderDeletePhotos(slug) {
                        currentDeleteAlbum = slug;
                        document.getElementById('deletePhotoAlbumInput').value = slug;

                        var filters = document.getElementById('galleryFilters');
                        var btns = filters.querySelectorAll('.gflt');
                        btns.forEach(function(b) {
                            b.className = b.getAttribute('data-slug') === slug ? 'gflt gflt-a' : 'gflt';
                        });

                        var area = document.getElementById('galleryPhotoArea');
                        if (!slug || !deletePhotoData[slug]) {
                            area.innerHTML = '<p class="description">点击上方相册名称查看照片</p>';
                            return;
                        }
                        var d = deletePhotoData[slug];
                        if (d.items.length === 0) {
                            area.innerHTML = '<p class="description">该相册暂无照片</p>';
                            return;
                        }
                        var sorted = d.items.slice();
                        sorted.sort(function(a, b) { return sortAsc ? a.mtime - b.mtime : b.mtime - a.mtime; });
                        var h = '<div class="gpg">';
                        sorted.forEach(function(item) {
                            h += '<label class="gpca">';
                            h += '<input type="checkbox" name="delete_photo_files[]" value="' + item.name + '">';
                            h += '<img src="' + d.baseUrl + item.name + '" loading="lazy" onerror="this.outerHTML=\'<span style=font-size:1.5em>🗑</span>\'">';
                            h += '<span title="' + item.name + '">' + item.name + '</span>';
                            h += '</label>';
                        });
                        h += '</div>';
                        h += '<p class="description" style="margin-top:0.5em">勾选要删除的照片后保存</p>';
                        area.innerHTML = h;
                    }

                    function toggleSort() {
                        sortAsc = !sortAsc;
                        var btn = document.getElementById('sortToggleBtn');
                        btn.innerHTML = sortAsc ? '↑ 最早优先' : '↓ 最新优先';
                        if (currentDeleteAlbum) renderDeletePhotos(currentDeleteAlbum);
                    }

                    document.addEventListener('DOMContentLoaded', function() {
                        var h = '<button type="button" class="gflt" data-slug="" onclick="renderDeletePhotos(\'\')">全部相册</button>';
                        Object.keys(deletePhotoData).forEach(function(slug) {
                            var d = deletePhotoData[slug];
                            h += '<button type="button" class="gflt" data-slug="' + slug + '" onclick="renderDeletePhotos(\'' + slug + '\')">' + d.name + ' <small>(' + d.items.length + ')</small></button>';
                        });
                        h += '<button type="button" class="gflt-sort" id="sortToggleBtn" onclick="toggleSort()">↓ 最新优先</button>';
                        document.getElementById('galleryFilters').innerHTML = h;
                    });
                    </script>                    </div>

                    <!-- 百宝箱管理 -->
                    <?php
                    $treasureItems = [];
                    $treasureFile = $dataDir . '/treasure/items.json';
                    if (file_exists($treasureFile)) {
                        $treasureItems = json_decode(file_get_contents($treasureFile), true) ?: [];
                    }
                    ?>
                    <div class="section-card" id="c-tools">
                    <h3>工具箱</h3>
                    <p class="description">工具箱里的工具不是手填的，而是<b>扫描 <code>html/tools/</code> 目录</b>自动发现的——每个子目录就是一个工具。下面改的名称、描述、分类、标签、排序会写回该目录下的 <code>info.json</code>；要加新工具，直接把一个文件夹丢进 <code>html/tools/</code> 即可。</p>

                    <label class="typecho-label" for="toolboxTitle">页面标题</label>
                    <input type="text" id="toolboxTitle" name="toolboxTitle" class="text w-100"
                           value="<?php echo htmlspecialchars($config['toolboxTitle'] ?? ''); ?>" placeholder="工具箱">

                    <label class="typecho-label" for="toolboxSub">页面副标题</label>
                    <input type="text" id="toolboxSub" name="toolboxSub" class="text w-100"
                           value="<?php echo htmlspecialchars($config['toolboxSub'] ?? ''); ?>" placeholder="在本站直接就能用的小工具">
                    <p class="description">留空则用默认值：标题「工具箱」、副标题「在本站直接就能用的小工具」。</p>

                    <h4 style="margin:1.4em 0 .5em;color:var(--primary);font-size:1em">工具列表</h4>
                    <?php if (count($toolList) > 0): ?>
                    <p class="description">共 <?php echo count($toolList); ?> 个目录，按「排序」升序显示，留空当作 999。</p>
                    <div class="tool-scroll">
                    <table class="crud-table tool-table">
                        <thead><tr>
                            <th>目录 / 入口</th><th>名称</th><th>描述</th><th>分类</th><th>标签</th><th>排序</th><th>状态</th><th>操作</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($toolList as $ti => $t): ?>
                        <tr>
                            <td>
                                <code style="font-size:.92em"><?php echo htmlspecialchars($t['slug']); ?></code>
                                <div style="font-size:.78em;line-height:1.4;margin-top:2px;color:<?php echo $t['entry'] === '' ? '#c0392b' : 'var(--gray)'; ?>">
                                    <?php echo $t['entry'] === '' ? '⚠ 没有入口 HTML' : htmlspecialchars($t['entry']); ?>
                                </div>
                            </td>
                            <td><?php if ($t['name'] !== '') { echo htmlspecialchars($t['name']); } else { echo '<span style="color:var(--gray)">取 &lt;title&gt;</span>'; } ?></td>
                            <td><?php if ($t['desc'] !== '') { echo htmlspecialchars($t['desc']); } else { echo '<span style="color:var(--gray)">—</span>'; } ?></td>
                            <td><?php echo htmlspecialchars($t['cat'] !== '' ? $t['cat'] : '其他'); ?></td>
                            <td><?php if (count($t['tags'])) { echo htmlspecialchars(implode(', ', $t['tags'])); } else { echo '<span style="color:var(--gray)">—</span>'; } ?></td>
                            <td><?php echo $t['order'] === 999 ? '<span style="color:var(--gray)">—</span>' : (int)$t['order']; ?></td>
                            <td><?php echo $t['hidden'] ? '<span style="color:#c0392b">已隐藏</span>' : '显示中'; ?></td>
                            <td><button type="button" class="btn btn-s" onclick="editTool(<?php echo $ti; ?>)">✏️ 编辑</button></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    <p class="description" style="grid-column:1/-1">「隐藏」只是不在前台列出，目录和文件都还在。标红表示这个目录里找不到入口 HTML，前台本来也不会显示它。</p>

                    <!-- 单个工具的编辑区：默认隐藏，点表格里的「编辑」才展开 -->
                    <div id="toolEditForm" style="display:none;border:1px solid var(--border);border-radius:10px;padding:1em 1.2em 1.1em;margin-top:.5em;background:var(--soft)">
                        <h4 id="toolEditTitle" style="margin:0 0 .5em;color:var(--primary);font-size:1em">编辑工具</h4>
                        <input type="hidden" id="toolSlug" name="tool_slug" value="">
                        <input type="hidden" name="save_tool" value="1">

                        <div class="grid-2" style="margin-top:.2em">
                            <div>
                                <label class="typecho-label" for="teName" style="margin-top:0">名称</label>
                                <input type="text" id="teName" name="tool_name" class="text w-100" placeholder="留空则自动读取页面 &lt;title&gt;">
                            </div>
                            <div>
                                <label class="typecho-label" for="teCat" style="margin-top:0">分类</label>
                                <input type="text" id="teCat" name="tool_cat" class="text w-100" list="toolCatList" placeholder="其他">
                                <datalist id="toolCatList">
                                    <?php
                                    $toolCatSeen = [];
                                    foreach ($toolList as $t) {
                                        if ($t['cat'] !== '' && !isset($toolCatSeen[$t['cat']])) {
                                            $toolCatSeen[$t['cat']] = 1;
                                            echo '<option value="' . htmlspecialchars($t['cat']) . '"></option>';
                                        }
                                    }
                                    ?>
                                </datalist>
                            </div>
                        </div>

                        <label class="typecho-label" for="teDesc">描述</label>
                        <input type="text" id="teDesc" name="tool_desc" class="text w-100" placeholder="一句话说明这个工具做什么">

                        <div class="grid-2">
                            <div>
                                <label class="typecho-label" for="teTags" style="margin-top:0">标签</label>
                                <input type="text" id="teTags" name="tool_tags" class="text w-100" placeholder="逗号分隔，例如：json, 格式化">
                            </div>
                            <div>
                                <label class="typecho-label" for="teOrder" style="margin-top:0">排序</label>
                                <input type="number" id="teOrder" name="tool_order" class="text w-100" placeholder="留空当作 999，数字小的排前面">
                            </div>
                        </div>

                        <div class="grid-2">
                            <div>
                                <label class="typecho-label" for="teEntry" style="margin-top:0">入口文件</label>
                                <input type="text" id="teEntry" name="tool_entry" class="text w-100" placeholder="留空自动找 index.html，通常不用填">
                            </div>
                            <div>
                                <label class="typecho-label" style="margin-top:0">隐藏</label>
                                <div style="padding-top:11px">
                                    <label style="font-weight:400;display:inline-flex;align-items:center;gap:.45em;cursor:pointer;font-size:.92em">
                                        <input type="checkbox" id="teHidden" name="tool_hidden" value="1"> 不在前台列出这个工具
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="grid-2" style="margin-top:1.1em">
                            <div>
                                <button type="button" class="btn primary" onclick="submitToolEdit()">保存修改</button>
                                <button type="button" class="btn" onclick="cancelToolEdit()" style="margin-left:.5em">取消</button>
                            </div>
                        </div>
                    </div>
                    <?php else: ?>
                    <p class="description">还没找到任何工具目录。在 <code>html/tools/</code> 下新建一个文件夹（名字只能用字母、数字、下划线、连字符），里面放一个 <code>index.html</code>，刷新本页就会出现；或者直接用下面的「上传工具包」。</p>
                    <?php endif; ?>

                    <h4 style="margin:1.7em 0 .5em;color:var(--primary);font-size:1em">上传工具包（ZIP）</h4>
                    <p class="description" style="grid-column:1/-1">把工具文件夹打成 zip 丢进来，会自动解压到 <code>html/tools/&lt;目录名&gt;/</code>，不用登录服务器传文件。压缩包里是 <code>pdfTools/index.html</code> 这种「一个文件夹包着」的结构也行，<code>index.html</code> 直接在最外层也行，会自动认。子目录、css、js、图片都照原样保留。</p>

                    <div class="hp-up">
                        <div class="hp-up-drop" id="hpUpDrop">
                            <input type="file" id="hpUpFile" accept=".zip,application/zip,application/x-zip-compressed" style="display:none">
                            <div class="hp-up-ico">⬆</div>
                            <div class="hp-up-main">把 zip 拖到这里，或者
                                <button type="button" class="btn btn-s" onclick="document.getElementById('hpUpFile').click()">选择文件</button>
                            </div>
                            <div class="hp-up-name" id="hpUpName">还没有选择文件</div>
                            <div class="hp-up-tip">只接受 .zip；建议单个包不超过 8MB，再大要调服务器 php.ini 的 upload_max_filesize / post_max_size</div>
                        </div>

                        <div class="grid-2 hp-up-opts">
                            <div>
                                <label class="typecho-label" for="hpUpDir" style="margin-top:0">目录名</label>
                                <input type="text" id="hpUpDir" class="text w-100" placeholder="留空就用压缩包文件名，例如 pdfTools">
                            </div>
                            <div>
                                <label class="typecho-label" style="margin-top:0">选项</label>
                                <div style="padding-top:11px">
                                    <label class="hp-up-chk"><input type="checkbox" id="hpUpOver"> 覆盖同名目录（旧的先备份）</label>
                                </div>
                            </div>
                        </div>

                        <div class="hp-up-act">
                            <button type="button" class="btn primary" id="hpUpBtn" onclick="hpUploadTool()">开始上传并解压</button>
                            <span class="hp-up-state" id="hpUpState"></span>
                        </div>

                        <div class="hp-up-progress" id="hpUpWrap"><div class="hp-up-bar" id="hpUpBar"></div></div>
                        <div class="hp-up-result" id="hpUpResult"></div>
                    </div>

                    <script>
                    /* 工具包上传：XHR 才能拿到 upload.onprogress 做进度条。
                       必须 POST 到当前页 URL 本身（token 是按 URL 生成的，换 URL 会 403），
                       靠 hp_upload_tool=1 让 PHP 认领并直接返回 JSON。 */
                    (function () {
                        var file = null;
                        var drop = document.getElementById('hpUpDrop');
                        var input = document.getElementById('hpUpFile');
                        var nameEl = document.getElementById('hpUpName');
                        var dirEl = document.getElementById('hpUpDir');
                        var overEl = document.getElementById('hpUpOver');
                        var btn = document.getElementById('hpUpBtn');
                        var wrap = document.getElementById('hpUpWrap');
                        var bar = document.getElementById('hpUpBar');
                        var stateEl = document.getElementById('hpUpState');
                        var resEl = document.getElementById('hpUpResult');
                        if (!drop || !input) return;

                        function fmtSize(n) {
                            if (n < 1024) return n + ' B';
                            if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
                            return (n / 1048576).toFixed(2) + ' MB';
                        }
                        function esc(s) {
                            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                            });
                        }
                        function suggestDir(name) {
                            var base = name.replace(/\.zip$/i, '');
                            base = base.replace(/[^A-Za-z0-9_-]+/g, '-').replace(/^[-_]+|[-_]+$/g, '');
                            return base.slice(0, 32);
                        }
                        function pick(f) {
                            if (!f) return;
                            if (!/\.zip$/i.test(f.name)) {
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '只认 .zip 文件，这个不是。';
                                return;
                            }
                            file = f;
                            nameEl.textContent = f.name + '（' + fmtSize(f.size) + '）';
                            nameEl.className = 'hp-up-name has';
                            if (!dirEl.value.trim()) dirEl.value = suggestDir(f.name);
                            resEl.className = 'hp-up-result';
                            resEl.innerHTML = '';
                        }

                        input.addEventListener('change', function () { pick(input.files && input.files[0]); });

                        drop.addEventListener('click', function (e) {
                            if (e.target.tagName !== 'BUTTON' && e.target.tagName !== 'INPUT') input.click();
                        });
                        ['dragenter', 'dragover'].forEach(function (ev) {
                            drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
                        });
                        ['dragleave', 'drop'].forEach(function (ev) {
                            drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
                        });
                        drop.addEventListener('drop', function (e) {
                            var dt = e.dataTransfer;
                            if (dt && dt.files && dt.files.length) pick(dt.files[0]);
                        });

                        window.hpUploadTool = function () {
                            if (!file) {
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '先选一个 zip 文件。';
                                return;
                            }
                            var tok = document.querySelector('#homepage-config-form input[name="_"]');
                            var fd = new FormData();
                            fd.append('_', tok ? tok.value : '');
                            fd.append('hp_upload_tool', '1');
                            fd.append('tool_zip', file, file.name);
                            fd.append('tool_dir', dirEl.value.trim());
                            if (overEl.checked) fd.append('tool_overwrite', '1');

                            btn.disabled = true;
                            wrap.className = 'hp-up-progress on';
                            bar.style.width = '0%';
                            stateEl.textContent = '正在上传…';
                            resEl.className = 'hp-up-result';
                            resEl.innerHTML = '';

                            var xhr = new XMLHttpRequest();
                            xhr.open('POST', window.location.href, true);

                            xhr.upload.onprogress = function (e) {
                                if (!e.lengthComputable) return;
                                var p = Math.round(e.loaded / e.total * 100);
                                bar.style.width = p + '%';
                                stateEl.textContent = '正在上传… ' + p + '%（' + fmtSize(e.loaded) + ' / ' + fmtSize(e.total) + '）';
                            };
                            xhr.upload.onload = function () {
                                bar.style.width = '100%';
                                stateEl.textContent = '上传完成，正在服务器上解压…';
                            };

                            xhr.onload = function () {
                                btn.disabled = false;
                                var d = null;
                                try { d = JSON.parse(xhr.responseText); } catch (err) { d = null; }

                                if (!d) {
                                    wrap.className = 'hp-up-progress';
                                    stateEl.textContent = '';
                                    resEl.className = 'hp-up-result err';
                                    resEl.innerHTML = '服务器没有返回正常结果（HTTP ' + xhr.status + '）。' +
                                        '最常见的原因是压缩包超过了服务器 post_max_size，被 PHP 直接截断了；' +
                                        '也可能是解压超时。换个更小的包，或调大 php.ini 后重试。';
                                    return;
                                }
                                if (!d.ok) {
                                    wrap.className = 'hp-up-progress';
                                    stateEl.textContent = '';
                                    resEl.className = 'hp-up-result err';
                                    resEl.innerHTML = '❌ ' + esc(d.msg);
                                    return;
                                }
                                bar.style.width = '100%';
                                stateEl.textContent = '完成';
                                var extra = [];
                                if (d.files) extra.push('解压 ' + d.files + ' 个文件');
                                if (d.entry) extra.push('入口 <code>' + esc(d.entry) + '</code>');
                                else extra.push('<b>没找到入口 HTML</b>（前台不会显示，可用下面的「编辑」指定）');
                                if (d.backup) extra.push('旧目录已备份到 <code>' + esc(d.backup) + '/</code>');
                                resEl.className = 'hp-up-result ok';
                                resEl.innerHTML = '✅ ' + esc(d.msg) + '，' + extra.join('，') + '。' +
                                    ' <button type="button" class="btn btn-s" onclick="location.reload()">刷新列表</button>';

                                file = null;
                                input.value = '';
                                nameEl.textContent = '还没有选择文件';
                                nameEl.className = 'hp-up-name';
                            };

                            xhr.onerror = function () {
                                btn.disabled = false;
                                wrap.className = 'hp-up-progress';
                                stateEl.textContent = '';
                                resEl.className = 'hp-up-result err';
                                resEl.innerHTML = '上传失败（网络中断或被服务器拒绝）。';
                            };

                            xhr.send(fd);
                        };
                    })();
                    </script>

                    <h4 style="margin:1.7em 0 .5em;color:var(--primary);font-size:1em">手动添加（应急）</h4>
                    <p class="description" style="grid-column:1/-1">上面的列表是扫目录扫出来的，这里补的是<b>扫不到的情况</b>：工具页放在了别处，或者接口一时不正常，先把入口挂上去。链接可以填站内路径（<code>/tools/xxx/index.html</code>），也可以直接填外部网址。手动条目和自动扫描出来的链接重复时，以目录为准，不会重复显示。</p>
                    <?php if (count($toolsManual) > 0): ?>
                    <div class="tool-scroll">
                    <table class="crud-table tool-table">
                        <thead><tr>
                            <th>名称</th><th>链接</th><th>分类</th><th>标签</th><th>排序</th><th>状态</th><th>操作</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($toolsManual as $mi => $m): ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)($m['title'] ?? '')); ?></td>
                            <td><code style="font-size:.88em"><?php echo htmlspecialchars((string)($m['url'] ?? '')); ?></code></td>
                            <td><?php echo htmlspecialchars((string)(($m['cat'] ?? '') !== '' ? $m['cat'] : '其他')); ?></td>
                            <td>
                                <?php
                                $mTags = (isset($m['tags']) && is_array($m['tags'])) ? $m['tags'] : [];
                                if ($mTags) { echo htmlspecialchars(implode(', ', $mTags)); } else { echo '<span style="color:var(--gray)">—</span>'; }
                                ?>
                            </td>
                            <td><?php echo (isset($m['order']) && (int)$m['order'] !== 999) ? (int)$m['order'] : '<span style="color:var(--gray)">—</span>'; ?></td>
                            <td><?php echo !empty($m['hidden']) ? '<span style="color:#c0392b">已隐藏</span>' : '显示中'; ?></td>
                            <td>
                                <button type="button" class="btn btn-s" onclick="editManualTool(<?php echo (int)$mi; ?>)">✏️ 编辑</button>
                                <button type="button" class="btn btn-s" style="color:red;margin-left:4px" onclick="deleteManualTool(<?php echo (int)$mi; ?>)">删除</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    <p class="description" style="grid-column:1/-1">共 <?php echo count($toolsManual); ?> 条手动条目。删掉只会去掉这条记录，不会动 <code>html/tools/</code> 里的任何文件。</p>
                    <?php else: ?>
                    <p class="description" style="grid-column:1/-1">还没有手动条目。正常情况下也不需要——工具靠目录自动出现。</p>
                    <?php endif; ?>

                    <div style="margin-top:.2em">
                        <button type="button" class="btn" onclick="addManualTool()">＋ 添加手动条目</button>
                    </div>

                    <!-- 手动条目表单：默认整块 disabled，点「添加 / 编辑」才启用（防止被「保存设置」一起提交） -->
                    <div id="manualToolForm" style="display:none;border:1px dashed var(--border);border-radius:10px;padding:1em 1.2em 1.1em;margin-top:.6em;background:var(--soft)">
                        <h4 id="manualToolTitle" style="margin:0 0 .5em;color:var(--primary);font-size:1em">添加手动条目</h4>
                        <input type="hidden" id="manualIdx" name="manual_idx" value="-1">
                        <input type="hidden" id="saveToolManual" name="save_tool_manual" value="1" disabled>

                        <div class="grid-2" style="margin-top:.2em">
                            <div>
                                <label class="typecho-label" for="mmTitle" style="margin-top:0">名称 <span style="color:#c0392b">*</span></label>
                                <input type="text" id="mmTitle" name="manual_title" class="text w-100" placeholder="卡片上显示的名字" disabled>
                            </div>
                            <div>
                                <label class="typecho-label" for="mmCat" style="margin-top:0">分类</label>
                                <input type="text" id="mmCat" name="manual_cat" class="text w-100" list="toolCatList" placeholder="其他" disabled>
                            </div>
                        </div>

                        <label class="typecho-label" for="mmUrl">链接 <span style="color:#c0392b">*</span></label>
                        <input type="text" id="mmUrl" name="manual_url" class="text w-100" placeholder="/tools/xxx/index.html 或 https://..." disabled>
                        <p class="description" style="margin:.35em 0 0">站内路径用 <code>/</code> 开头（相对网站根目录）；外部网址要带 <code>http://</code> 或 <code>https://</code>。只填 <code>/</code> 之类的伪协议会被丢弃。</p>

                        <label class="typecho-label" for="mmDesc">描述</label>
                        <input type="text" id="mmDesc" name="manual_desc" class="text w-100" placeholder="一句话说明这个工具做什么" disabled>

                        <div class="grid-2">
                            <div>
                                <label class="typecho-label" for="mmTags" style="margin-top:0">标签</label>
                                <input type="text" id="mmTags" name="manual_tags" class="text w-100" placeholder="逗号分隔，例如：json, 格式化" disabled>
                            </div>
                            <div>
                                <label class="typecho-label" for="mmOrder" style="margin-top:0">排序</label>
                                <input type="number" id="mmOrder" name="manual_order" class="text w-100" placeholder="留空当作 999，数字小的排前面" disabled>
                            </div>
                        </div>

                        <label class="typecho-label">隐藏</label>
                        <div style="padding-top:9px">
                            <label style="font-weight:400;display:inline-flex;align-items:center;gap:.45em;cursor:pointer;font-size:.92em">
                                <input type="checkbox" id="mmHidden" name="manual_hidden" value="1" disabled> 不在前台列出这一条
                            </label>
                        </div>

                        <div class="grid-2" style="margin-top:1.1em">
                            <div>
                                <button type="button" class="btn primary" onclick="submitManualTool()">保存</button>
                                <button type="button" class="btn" onclick="cancelManualTool()" style="margin-left:.5em">取消</button>
                            </div>
                        </div>
                    </div>

                    <script>
                    /* 工具箱：点「编辑」把这一条填进下面的表单；保存由 PHP 写回该目录的 info.json */
                    var _tpData = <?php echo json_encode(array_map(function ($t) {
                        return [
                            'slug'   => $t['slug'],
                            'name'   => $t['name'],
                            'desc'   => $t['desc'],
                            'cat'    => $t['cat'],
                            'tags'   => $t['tags'],
                            'order'  => $t['order'] === 999 ? '' : $t['order'],
                            'entry'  => isset($t['meta']['entry']) ? (string)$t['meta']['entry'] : '',
                            'hidden' => $t['hidden'],
                        ];
                    }, $toolList), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

                    function editTool(i) {
                        var d = _tpData[i];
                        if (!d) return;
                        document.getElementById('toolSlug').value = d.slug;
                        document.getElementById('teName').value = d.name || '';
                        document.getElementById('teDesc').value = d.desc || '';
                        document.getElementById('teCat').value = d.cat || '';
                        document.getElementById('teTags').value = Array.isArray(d.tags) ? d.tags.join(', ') : (d.tags || '');
                        document.getElementById('teOrder').value = (d.order === '' || d.order == null) ? '' : d.order;
                        document.getElementById('teEntry').value = d.entry || '';
                        document.getElementById('teHidden').checked = !!d.hidden;
                        document.getElementById('toolEditTitle').textContent = '编辑工具：' + (d.name || d.slug);
                        var box = document.getElementById('toolEditForm');
                        box.style.display = 'block';
                        box.scrollIntoView({behavior:'smooth', block:'center'});
                    }
                    function cancelToolEdit() {
                        document.getElementById('toolSlug').value = '';
                        ['teName','teDesc','teCat','teTags','teOrder','teEntry'].forEach(function (id) {
                            document.getElementById(id).value = '';
                        });
                        document.getElementById('teHidden').checked = false;
                        document.getElementById('toolEditForm').style.display = 'none';
                        document.getElementById('toolEditTitle').textContent = '编辑工具';
                    }
                    /* 只提交这一个工具：禁用「添加条目」开关，免得把添加区里填了一半的内容也一起交上去 */
                    function submitToolEdit() {
                        var f = document.getElementById('homepage-config-form');
                        if (!document.getElementById('toolSlug').value) { alert('请先用表格里的「编辑」选一个工具'); return; }
                        var add = f.querySelector('input[name="add_treasure"]');
                        if (add) add.disabled = true;
                        var dels = f.querySelectorAll('input[name="delete_treasure"]');
                        for (var i = 0; i < dels.length; i++) dels[i].disabled = true;
                        var sv = f.querySelector('input[name="save_tool_manual"]');
                        if (sv) sv.disabled = true;
                        f.submit();
                    }

                    /* ── 手动条目（应急）──────────────────────────────────────
                       整块默认 disabled：平时点底部「保存设置」时这些字段根本不参与提交，
                       只有点「＋ 添加 / ✏️ 编辑」才启用。save_tool_manual 更是一直 disabled，
                       只在真正提交那一刻打开，避免空表单被别的按钮顺手交上去。 */
                    var _tmData = <?php echo json_encode(array_values($toolsManual), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    var _mmIds = ['mmTitle', 'mmCat', 'mmUrl', 'mmDesc', 'mmTags', 'mmOrder', 'mmHidden'];

                    function _manualEnable(on) {
                        _mmIds.forEach(function (id) {
                            var el = document.getElementById(id);
                            if (el) el.disabled = !on;
                        });
                    }
                    function _manualClear() {
                        ['mmTitle', 'mmCat', 'mmUrl', 'mmDesc', 'mmTags', 'mmOrder'].forEach(function (id) {
                            document.getElementById(id).value = '';
                        });
                        document.getElementById('mmHidden').checked = false;
                        document.getElementById('manualIdx').value = '-1';
                    }
                    function addManualTool() {
                        _manualClear();
                        document.getElementById('manualToolTitle').textContent = '添加手动条目';
                        _manualEnable(true);
                        var box = document.getElementById('manualToolForm');
                        box.style.display = 'block';
                        box.scrollIntoView({behavior:'smooth', block:'center'});
                        document.getElementById('mmTitle').focus();
                    }
                    function editManualTool(i) {
                        var d = _tmData[i];
                        if (!d) return;
                        document.getElementById('manualIdx').value = i;
                        document.getElementById('mmTitle').value = d.title || '';
                        document.getElementById('mmCat').value = d.cat || '';
                        document.getElementById('mmUrl').value = d.url || '';
                        document.getElementById('mmDesc').value = d.desc || '';
                        document.getElementById('mmTags').value = Array.isArray(d.tags) ? d.tags.join(', ') : (d.tags || '');
                        document.getElementById('mmOrder').value = (d.order == null || d.order === 999) ? '' : d.order;
                        document.getElementById('mmHidden').checked = !!d.hidden;
                        document.getElementById('manualToolTitle').textContent = '编辑手动条目：' + (d.title || '');
                        _manualEnable(true);
                        var box = document.getElementById('manualToolForm');
                        box.style.display = 'block';
                        box.scrollIntoView({behavior:'smooth', block:'center'});
                    }
                    function cancelManualTool() {
                        _manualClear();
                        _manualEnable(false);
                        document.getElementById('manualToolForm').style.display = 'none';
                        document.getElementById('manualToolTitle').textContent = '添加手动条目';
                    }
                    function submitManualTool() {
                        var f = document.getElementById('homepage-config-form');
                        var title = document.getElementById('mmTitle').value.trim();
                        var url = document.getElementById('mmUrl').value.trim();
                        if (!title) { alert('请填名称'); document.getElementById('mmTitle').focus(); return; }
                        if (!url) { alert('请填链接，例如 /tools/xxx/index.html'); document.getElementById('mmUrl').focus(); return; }

                        /* 只交这一条：关掉同一个 form 里别的「添加 / 编辑」开关。
                           16 张卡共用一个 form，不关就会顺带把百宝箱添加区、工具编辑区一起提交。 */
                        var add = f.querySelector('input[name="add_treasure"]');
                        if (add) add.disabled = true;
                        var dts = f.querySelectorAll('input[name="delete_treasure"]');
                        for (var i = 0; i < dts.length; i++) dts[i].disabled = true;
                        ['tool_slug', 'save_tool'].forEach(function (n) {
                            var el = f.querySelector('input[name="' + n + '"]');
                            if (el) el.disabled = true;
                        });
                        document.getElementById('saveToolManual').disabled = false;
                        f.submit();
                    }
                    function deleteManualTool(i) {
                        var d = _tmData[i] || {};
                        if (!confirm('确定删除手动条目「' + (d.title || i) + '」吗？\n只删这条记录，不会动 html/tools/ 里的文件。')) return;
                        var f = document.getElementById('homepage-config-form');
                        var add = f.querySelector('input[name="add_treasure"]');
                        if (add) add.disabled = true;
                        ['tool_slug', 'save_tool'].forEach(function (n) {
                            var el = f.querySelector('input[name="' + n + '"]');
                            if (el) el.disabled = true;
                        });
                        var inp = document.createElement('input');
                        inp.type = 'hidden';
                        inp.name = 'delete_tool_manual';
                        inp.value = i;
                        f.appendChild(inp);
                        f.submit();
                    }
                    </script>
                    </div>

                    <div class="section-card" id="c-treasure">
                    <h3>百宝箱</h3>
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label" for="treasureTitle">页面标题</label>
                            <input type="text" id="treasureTitle" name="treasureTitle" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['treasureTitle'] ?? '百宝箱'); ?>">
                        </div>
                    </div>

                    <h4 style="margin:0.8em 0 0.4em;color:var(--primary);font-size:1em">条目列表</h4>
                    <p class="description">共 <?php echo count($treasureItems); ?> 项</p>
                    <?php if (count($treasureItems) > 0): ?>
                    <table class="crud-table">
                        <thead><tr><th>#</th><th>标题</th><th>分类</th><th>标签</th><th>操作</th></tr></thead>
                        <tbody>
                        <?php foreach ($treasureItems as $ti => $tv): ?>
                        <tr>
                            <td><?php echo $ti; ?></td>
                            <td><?php echo htmlspecialchars($tv['title'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($tv['cat'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars(implode(', ', $tv['tags'] ?? [])); ?></td>
                            <td><button type="button" class="btn btn-s" onclick="editTreasure(<?php echo $ti; ?>)">✏️ 编辑</button>
                                <button type="button" class="btn btn-s" style="color:red"
                                onclick="if(confirm('确定删除「<?php echo htmlspecialchars(addslashes($tv['title'])); ?>」吗？')){var f=document.getElementById('homepage-config-form');var inp=document.createElement('input');inp.type='hidden';inp.name='delete_treasure';inp.value='<?php echo $ti; ?>';f.appendChild(inp);f.submit()}">删除</button></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>

                    <!-- 分类管理 -->
                    <hr style="margin:0.8em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">分类管理</h4>
                    <?php
                    $treasureCats = [];
                    foreach ($treasureItems as $tv) {
                        $c = $tv['cat'] ?? '未分类';
                        $treasureCats[$c] = ($treasureCats[$c] ?? 0) + 1;
                    }
                    ksort($treasureCats);
                    ?>
                    <table class="crud-table">
                        <thead><tr><th>分类</th><th>条目数</th><th>操作</th></tr></thead>
                        <tbody>
                        <?php foreach ($treasureCats as $cn => $cc): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cn); ?></td>
                            <td><?php echo $cc; ?></td>
                            <td>
                                <button type="button" class="btn btn-s" onclick="var nn=prompt('新名称','<?php echo htmlspecialchars(addslashes($cn)); ?>');if(nn&&nn!='<?php echo htmlspecialchars(addslashes($cn)); ?>'){var f=document.getElementById('homepage-config-form');var i1=document.createElement('input');i1.type='hidden';i1.name='rename_cat_old';i1.value='<?php echo htmlspecialchars(addslashes($cn)); ?>';f.appendChild(i1);var i2=document.createElement('input');i2.type='hidden';i2.name='rename_cat_new';i2.value=nn;f.appendChild(i2);f.submit()}">✏️ 重命名</button>
                                <button type="button" class="btn btn-s" style="color:red" onclick="if(confirm('确定删除分类「<?php echo htmlspecialchars(addslashes($cn)); ?>」吗？该分类下 <?php echo $cc; ?> 条条目将移至「未分类」')){var f=document.getElementById('homepage-config-form');var i=document.createElement('input');i.type='hidden';i.name='delete_cat';i.value='<?php echo htmlspecialchars(addslashes($cn)); ?>';f.appendChild(i);f.submit()}">🗑 删除</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <hr style="margin:0.8em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em">添加条目</h4>
                    <input type="hidden" name="add_treasure" value="1">
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label">标题</label>
                            <input type="text" name="treasure_title" class="text w-100">
                        </div>
                        <div>
                            <label class="typecho-label">分类</label>
                            <select id="treasureCatSelect" name="treasure_cat" class="text w-100" onchange="document.getElementById('treasureCatNew').style.display=this.value==='__new__'?'block':'none'">
                                <option value="">— 选择已有 —</option>
                                <?php foreach ($treasureCats as $cn => $cc): ?>
                                <option value="<?php echo htmlspecialchars($cn); ?>"><?php echo htmlspecialchars($cn); ?> (<?php echo $cc; ?>)</option>
                                <?php endforeach; ?>
                                <option value="__new__">—— 新建分类 ——</option>
                            </select>
                            <input type="text" id="treasureCatNew" name="treasure_cat_new" class="text w-100" style="display:none;margin-top:4px" placeholder="输入新分类名称">
                        </div>
                    </div>
                    <label class="typecho-label">描述</label>
                    <input type="text" name="treasure_desc" class="text w-100" placeholder="简短描述">
                    <div class="grid-2">
                        <div>
                            <label class="typecho-label">链接</label>
                            <input type="text" name="treasure_url" class="text w-100" placeholder="可选，如 https://...">
                        </div>
                        <div>
                            <label class="typecho-label">标签</label>
                            <input type="text" name="treasure_tags" class="text w-100" placeholder="逗号分隔，如：json,工具">
                        </div>
                    </div>
                    <label class="typecho-label">代码内容</label>
                    <textarea name="treasure_code" class="text w-100" rows="3" style="font-family:monospace;font-size:12px" placeholder="可选，代码片段或备忘内容"></textarea>

                    <hr style="margin:0.8em 0">
                    <h4 style="margin:0 0 0.6em 0;color:var(--primary);font-size:1em" id="editTreasureTitle">编辑条目</h4>
                    <div id="editTreasureForm" style="display:none">
                        <input type="hidden" name="edit_treasure" id="editTreasureIdx" value="-1">
                        <div class="grid-2">
                            <div>
                                <label class="typecho-label">标题</label>
                                <input type="text" name="edit_tr_title" id="editTrTitle" class="text w-100">
                            </div>
                            <div>
                                <label class="typecho-label">分类</label>
                                <input type="text" name="edit_tr_cat" id="editTrCat" class="text w-100" list="treasureCatList" placeholder="留空 = 未分类">
                            </div>
                        </div>
                        <label class="typecho-label">描述</label>
                        <input type="text" name="edit_tr_desc" id="editTrDesc" class="text w-100" placeholder="简短描述">
                        <div class="grid-2">
                            <div>
                                <label class="typecho-label">链接</label>
                                <input type="text" name="edit_tr_url" id="editTrUrl" class="text w-100" placeholder="可选，如 https://...">
                            </div>
                            <div>
                                <label class="typecho-label">标签</label>
                                <input type="text" name="edit_tr_tags" id="editTrTags" class="text w-100" placeholder="逗号分隔，如：json,工具">
                            </div>
                        </div>
                        <label class="typecho-label">代码内容</label>
                        <textarea name="edit_tr_code" id="editTrCode" class="text w-100" rows="3" style="font-family:monospace;font-size:12px" placeholder="可选，代码片段或备忘内容"></textarea>
                        <div style="margin-top:0.7em">
                            <button type="button" class="btn primary" onclick="submitEditTreasure()">保存修改</button>
                            <button type="button" class="btn" onclick="cancelEditTreasure()" style="margin-left:0.6em">取消</button>
                        </div>
                    </div>
                    <datalist id="treasureCatList"><?php foreach ($treasureCats as $cn => $cc): ?><option value="<?php echo htmlspecialchars($cn); ?>"><?php endforeach; ?></datalist>
                    <script>
                    var _trData = <?php echo json_encode(array_values($treasureItems), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    var _trFields = ['editTrTitle','editTrCat','editTrDesc','editTrUrl','editTrTags','editTrCode'];
                    function editTreasure(idx) {
                        var d = _trData[idx];
                        if (!d) return;
                        var tg = d.tags;
                        document.getElementById('editTreasureIdx').value = idx;
                        document.getElementById('editTrTitle').value = d.title || '';
                        document.getElementById('editTrCat').value = d.cat || '';
                        document.getElementById('editTrDesc').value = d.desc || '';
                        document.getElementById('editTrUrl').value = d.url || '';
                        document.getElementById('editTrTags').value = Array.isArray(tg) ? tg.join(', ') : (tg || '');
                        document.getElementById('editTrCode').value = d.code || '';
                        document.getElementById('editTreasureForm').style.display = 'block';
                        document.getElementById('editTreasureTitle').textContent = '编辑条目：' + (d.title || '');
                        document.getElementById('editTreasureForm').scrollIntoView({behavior:'smooth', block:'center'});
                    }
                    function cancelEditTreasure() {
                        document.getElementById('editTreasureIdx').value = -1;
                        _trFields.forEach(function(id){ document.getElementById(id).value = ''; });
                        document.getElementById('editTreasureForm').style.display = 'none';
                        document.getElementById('editTreasureTitle').textContent = '编辑条目';
                    }
                    /* 保存修改时禁用「添加条目」的开关，避免顺手把添加区内容也一起提交 */
                    function submitEditTreasure() {
                        var f = document.getElementById('homepage-config-form');
                        var add = f.querySelector('input[name="add_treasure"]');
                        if (add) add.disabled = true;
                        var dels = f.querySelectorAll('input[name="delete_treasure"]');
                        for (var i = 0; i < dels.length; i++) dels[i].disabled = true;
                        f.submit();
                    }
                    </script>
                    </div>

                    <div class="section-card" id="c-treasure-deco">
                    <h3>百宝箱装饰</h3>
                    <p class="description">在页面两侧显示装饰图片，固定不随滚动移动</p>
                    <label class="typecho-label">
                        <input type="checkbox" name="treasureDecoShow" value="1" <?php echo ($config['treasureDecoShow'] ?? '0') === '1' ? 'checked' : ''; ?>>
                        显示装饰
                    </label>
                    <div style="display:flex;gap:1em;margin-top:0.6em">
                        <div style="flex:1">
                            <h4 style="margin:0 0 0.4em;color:var(--primary);font-size:0.95em">左侧（最多3个）</h4>
                            <?php for ($i = 1; $i <= 3; $i++):
                                $slot = 'treasureDecoLeft' . $i;
                                $val = $config[$slot] ?? '';
                                $fileKey = $slot . '_file';
                                $previewId = 'decoLeftPreview' . $i;
                            ?>
                            <div style="margin-bottom:1em;border:1px solid var(--border);border-radius:4px;padding:0.6em">
                                <label class="typecho-label">图片 <?php echo $i; ?></label>
                                <input type="text" name="<?php echo $slot; ?>" class="text w-100" value="<?php echo htmlspecialchars($val); ?>" placeholder="图片路径或URL">
                                <div style="margin-top:4px;display:flex;gap:6px;align-items:center">
                                    <input type="file" name="<?php echo $fileKey; ?>" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif"
                                           style="font-size:0.85em;flex:1" onchange="previewUpload(this,'<?php echo $previewId; ?>')">
                                    <?php if ($val): ?>
                                    <?php /* 必须用 button：后台 common-js.php 会给所有非 # 开头的 a 硬加 target="_blank"，
                                             用 <a href="javascript:void(0)"> 点击时会额外弹一个 about:blank 标签。 */ ?>
                                    <button type="button" onclick="var i=this.parentNode.parentNode.querySelector('input[type=text]');i.value='';i.form.submit()" style="font-size:0.82em;color:#d33;background:none;border:none;padding:0;cursor:pointer;font-family:inherit;line-height:1.2">清除</button>
                                    <?php endif; ?>
                                </div>
                                <div id="<?php echo $previewId; ?>" style="margin-top:4px;<?php echo $val ? '' : 'display:none' ?>">
                                    <img src="<?php echo $val ? htmlspecialchars($val) : ''; ?>" style="max-width:60px;max-height:60px;border-radius:4px;border:1px solid var(--border)">
                                </div>
                            </div>
                            <?php endfor; ?>
                        </div>
                        <div style="flex:1">
                            <h4 style="margin:0 0 0.4em;color:var(--primary);font-size:0.95em">右侧（最多3个）</h4>
                            <?php for ($i = 1; $i <= 3; $i++):
                                $slot = 'treasureDecoRight' . $i;
                                $val = $config[$slot] ?? '';
                                $fileKey = $slot . '_file';
                                $previewId = 'decoRightPreview' . $i;
                            ?>
                            <div style="margin-bottom:1em;border:1px solid var(--border);border-radius:4px;padding:0.6em">
                                <label class="typecho-label">图片 <?php echo $i; ?></label>
                                <input type="text" name="<?php echo $slot; ?>" class="text w-100" value="<?php echo htmlspecialchars($val); ?>" placeholder="图片路径或URL">
                                <div style="margin-top:4px;display:flex;gap:6px;align-items:center">
                                    <input type="file" name="<?php echo $fileKey; ?>" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/gif"
                                           style="font-size:0.85em;flex:1" onchange="previewUpload(this,'<?php echo $previewId; ?>')">
                                    <?php if ($val): ?>
                                    <?php /* 必须用 button：后台 common-js.php 会给所有非 # 开头的 a 硬加 target="_blank"，
                                             用 <a href="javascript:void(0)"> 点击时会额外弹一个 about:blank 标签。 */ ?>
                                    <button type="button" onclick="var i=this.parentNode.parentNode.querySelector('input[type=text]');i.value='';i.form.submit()" style="font-size:0.82em;color:#d33;background:none;border:none;padding:0;cursor:pointer;font-family:inherit;line-height:1.2">清除</button>
                                    <?php endif; ?>
                                </div>
                                <div id="<?php echo $previewId; ?>" style="margin-top:4px;<?php echo $val ? '' : 'display:none' ?>">
                                    <img src="<?php echo $val ? htmlspecialchars($val) : ''; ?>" style="max-width:60px;max-height:60px;border-radius:4px;border:1px solid var(--border)">
                                </div>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                    </div>

                    <div class="hp-group-head" id="g-adv">
                        <span class="bar"></span>
                        <h2>高级</h2>
                        <span class="hint">自定义代码，非必要勿改</span>
                    </div>

                    <div class="section-card" id="c-adv">
                    <h3>高级设置</h3>
                    <label class="typecho-label" for="customHeadCode">自定义 Head 代码</label>
                    <textarea id="customHeadCode" name="customHeadCode" class="text w-100 mono"
                              rows="4"><?php echo htmlspecialchars($config['customHeadCode']); ?></textarea>
                    <p class="description">会插入到所有页面的 &lt;head&gt;，可放统计代码、字体、样式表等</p>

                    <label class="typecho-label" for="customCss">自定义 CSS</label>
                    <textarea id="customCss" name="customCss" class="text w-100 mono"
                              rows="6"><?php echo htmlspecialchars($config['customCss']); ?></textarea>
                    <p class="description">覆盖全站默认样式</p>
                    </div>

                    </div>

                    <div class="hp-savebar">
                        <span class="tip">改完记得保存</span>
                        <button type="submit" class="btn primary"><?php _e('保存设置'); ?></button>
                    </div>
                    </div>
                    </div>

                    <script>
                    (function () {
                        var form = document.getElementById('homepage-config-form');
                        if (!form) return;
                        var body = form.querySelector('.hp-pane-body');
                        var side = form.querySelector('.hp-side');
                        var titleEl = document.getElementById('hp-pane-title');
                        var subEl = document.getElementById('hp-pane-sub');
                        if (!body || !side || !titleEl) return;

                        var links = [].slice.call(side.querySelectorAll('a'));
                        var cards = [].slice.call(body.querySelectorAll('.section-card'));
                        if (!links.length || !cards.length) return;

                        /* 每张卡属于哪个分区、该分区的说明文字（分区头既是分组名也存副标题） */
                        var groupOf = {}, subOf = {}, cur = '';
                        [].slice.call(body.children).forEach(function (n) {
                            if (!n.classList) return;
                            if (n.classList.contains('hp-group-head')) {
                                var h = n.querySelector('h2');
                                var hint = n.querySelector('.hint');
                                cur = h ? h.textContent.replace(/\s+/g, '') : '';
                                subOf[cur] = hint ? hint.textContent.replace(/\s+/g, ' ').trim() : '';
                            } else if (n.classList.contains('section-card')) {
                                groupOf[n.id] = cur;
                            }
                        });

                        function setActive(id) {
                            var card = document.getElementById(id);
                            if (!card) return;
                            links.forEach(function (a) {
                                a.classList.toggle('active', a.getAttribute('href') === '#' + id);
                            });
                            cards.forEach(function (c) {
                                c.classList.toggle('is-on', c === card);
                            });
                            var h3 = card.querySelector('h3');
                            titleEl.textContent = h3 ? h3.textContent.replace(/\s+/g, '') : id;
                            if (subEl) subEl.textContent = subOf[groupOf[id] || ''] || '';
                            body.scrollTop = 0;
                        }

                        links.forEach(function (a) {
                            a.addEventListener('click', function (e) {
                                var id = a.getAttribute('href').slice(1);
                                if (!document.getElementById(id)) return;
                                e.preventDefault();
                                setActive(id);
                                if (history.replaceState) history.replaceState(null, '', '#' + id);
                                /* 记住位置：保存提交后页面会刷新，回来还是这一区 */
                                try { localStorage.setItem('hpPaneId', id); } catch (err) {}
                            });
                        });

                        /* 接管后才隐藏其余卡片：万一脚本出错，全部字段依然可见可提交 */
                        form.classList.add('hp-ready');

                        var start = (location.hash || '').replace('#', '');
                        if (!start) { try { start = localStorage.getItem('hpPaneId') || ''; } catch (err) {} }
                        var card = start && document.getElementById(start);
                        setActive(card && card.classList.contains('section-card') ? start : cards[0].id);
                    })();
                    </script>
                </form>
            </div>
        </div>
    </div>
</main>
<?php
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'copyright.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'common-js.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'form-js.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'footer.php';
?>
<script>
function previewUpload(input, previewId) {
  var preview = document.getElementById(previewId);
  var img = preview.querySelector("img");
  if (input.files && input.files[0]) {
    var reader = new FileReader();
    reader.onload = function (e) { img.src = e.target.result; preview.style.display = "block"; };
    reader.readAsDataURL(input.files[0]);
  }
}
</script>
