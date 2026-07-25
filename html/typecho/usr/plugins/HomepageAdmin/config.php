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
        'avatarPath', 'showBilibili', 'showSnake', 'showQuotes', 'showAvatar', 'darkModeDefault',
        'quotesFile', 'quotesSpeed', 'bilibiliMid', 'githubCacheTtl',
        'siteBlogName', 'siteBlogDesc', 'siteBlogLink',
        'siteGalleryName', 'siteGalleryDesc', 'siteGalleryLink',
        'siteToolboxName', 'siteToolboxDesc', 'siteToolboxLink',
        'siteWikiName', 'siteWikiDesc', 'siteWikiLink',
        'treasureTitle',
        'customHeadCode', 'customCss',
        'treasureDecoShow', 'treasureDecoLeft1', 'treasureDecoLeft2', 'treasureDecoLeft3',
        'treasureDecoRight1', 'treasureDecoRight2', 'treasureDecoRight3',
        'bgImage', 'bgBlur', 'bgOverlayOpacity', 'themeColor',
    ];
    $config = [];
    foreach ($fields as $f) {
        $config[$f] = $request->get($f, '');
    }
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
    file_put_contents($notesCfgPath, json_encode($notesCfg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    $newSiteName = trim($request->get('new_site_name', ''));
    $newSiteUrl  = trim($request->get('new_site_url', ''));
    if ($newSiteName !== '' && $newSiteUrl !== '') {
        $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]/u', '', $newSiteName);
        $slug = $slug ?: 'site-' . uniqid();
        $targetDir = $sitesDir . '/' . $slug;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        file_put_contents($targetDir . '/info.json', json_encode(['name' => $newSiteName, 'url' => $newSiteUrl], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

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
    file_put_contents($configFile, json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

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
            file_put_contents($skillsFile, json_encode($skills, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
        file_put_contents($skillsFile, json_encode(array_values($newSkills), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
            file_put_contents($skillsFile, json_encode($ordered, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
        file_put_contents($targetDir . '/info.json', json_encode($info, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
        file_put_contents($infoFile, json_encode($info, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
            file_put_contents($treasureFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
    }

    // 百宝箱：删除条目
    $deleteTreasureIdx = $request->get('delete_treasure', -1);
    if ($deleteTreasureIdx >= 0 && file_exists($treasureFile)) {
        $items = json_decode(file_get_contents($treasureFile), true) ?: [];
        if (isset($items[$deleteTreasureIdx])) {
            array_splice($items, $deleteTreasureIdx, 1);
            file_put_contents($treasureFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
            file_put_contents($treasureFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
            file_put_contents($treasureFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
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
            file_put_contents($announceFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
    }

    // 删除公告
    $deleteAnnIdx = $request->get('delete_announcement', -1);
    if ($deleteAnnIdx >= 0 && file_exists($announceFile)) {
        $items = json_decode(file_get_contents($announceFile), true) ?: [];
        if (isset($items[$deleteAnnIdx])) {
            array_splice($items, $deleteAnnIdx, 1);
            file_put_contents($announceFile, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
            file_put_contents($announceFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
            file_put_contents($announceFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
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
    'avatarPath' => './static/img/logo.png',
    'showBilibili' => '1', 'showSnake' => '1', 'showQuotes' => '1', 'showAvatar' => '1',
    'darkModeDefault' => 'Light',
    'quotesFile' => 'lezi.json', 'quotesSpeed' => '80',
    'bilibiliMid' => '1030667057', 'githubCacheTtl' => '3600',
    'siteBlogName' => '博客', 'siteBlogDesc' => '技术文章与生活随笔', 'siteBlogLink' => './blog/',
    'siteGalleryName' => '相册', 'siteGalleryDesc' => '镜头下的瞬间', 'siteGalleryLink' => '#',
    'siteToolboxName' => '工具箱', 'siteToolboxDesc' => '在线小工具合集', 'siteToolboxLink' => '#',
    'siteWikiName' => '百宝箱', 'siteWikiDesc' => '杂七杂八的收藏', 'siteWikiLink' => './treasure/',
    'treasureTitle' => '百宝箱',
    'treasureDecoShow' => '0',
    'treasureDecoLeft1' => '', 'treasureDecoLeft2' => '', 'treasureDecoLeft3' => '',
    'treasureDecoRight1' => '', 'treasureDecoRight2' => '', 'treasureDecoRight3' => '',
    'customHeadCode' => '', 'customCss' => '',
    'bgImage' => '', 'bgBlur' => '0', 'bgOverlayOpacity' => '0.85', 'themeColor' => '',
];
$config = array_merge($defaults, json_decode(file_get_contents($configFile), true) ?: []);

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
            <div class="col-mb-12 col-tb-8 col-tb-offset-2">
                <form id="homepage-config-form" method="post" enctype="multipart/form-data" action="<?php echo $currentUrl; ?>">
                    <input type="hidden" name="_" value="<?php echo $formToken; ?>">
                    <style>
                    #homepage-config-form .section-card { background:var(--bg); border:1px solid var(--border); border-radius:6px; padding:1.2em 1.5em; margin-bottom:1.5em }
                    #homepage-config-form .section-card h3 { margin:0 0 0.3em 0; padding:0; border:none; color:var(--primary); font-size:1.1em }
                    #homepage-config-form .section-card > .description { color:var(--gray); font-size:0.9em; margin-bottom:1em }
                    #homepage-config-form .typecho-label { display:block; font-weight:600; color:var(--text); margin-top:0.8em }
                    #homepage-config-form .typecho-label:first-of-type { margin-top:0 }
                    #homepage-config-form .text, #homepage-config-form select.text { margin-top:0.2em; border:1px solid var(--border); border-radius:4px; padding:0.45em 0.8em; transition:border-color .2s,box-shadow .2s }
                    #homepage-config-form select.text { padding-top:0.4em; padding-bottom:0.45em }
                    #homepage-config-form .text:focus, #homepage-config-form select.text:focus { border-color:var(--primary); box-shadow:0 0 0 2px rgba(66,133,244,0.15); outline:none }
                    #homepage-config-form .description { margin-top:0.2em; color:var(--gray); font-size:0.88em }
                    #homepage-config-form .grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:1em }
                    #homepage-config-form .grid-2 .card-item { background:var(--bg); border:1px solid var(--border); border-radius:4px; padding:1em }
                    #homepage-config-form .grid-2 .card-item .typecho-label { font-size:0.88em; color:var(--gray); margin-top:0.5em }
                    #homepage-config-form .grid-2 .card-item .typecho-label:first-child { margin-top:0 }
                    #homepage-config-form .btn.primary { padding:0.6em 2em; font-size:0.95em; border-radius:4px; transition:opacity .2s }
                    #homepage-config-form .btn.primary:hover { opacity:0.85 }
                    #homepage-config-form hr { border:none; border-top:1px solid var(--border); margin:1.5em 0 }
                    @media (max-width:768px) { #homepage-config-form .grid-2 { grid-template-columns:1fr } }
                    </style>

                    <div class="section-card">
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
                    </div>
                    <div class="section-card">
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

                    <label class="typecho-label" for="homepageTags">标签（逗号分隔）</label>
                    <input type="text" id="homepageTags" name="homepageTags" class="text w-100"
                           value="<?php echo htmlspecialchars($config['homepageTags']); ?>">

                    <label class="typecho-label" for="homepageFooter">页脚文字</label>
                    <input type="text" id="homepageFooter" name="homepageFooter" class="text w-100"
                           value="<?php echo htmlspecialchars($config['homepageFooter']); ?>">
                    </div>
                    <div class="section-card">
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
                    <p class="description">当前：<img src="<?php echo $frameUrl; ?>" style="width:24px;height:24px;vertical-align:middle"> 已上传头像框</p>
                    <?php endif; ?>

                    <label class="typecho-label" for="showAvatar">显示头像</label>
                    <select id="showAvatar" name="showAvatar" class="text">
                        <?php foreach ($yesNo as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $config['showAvatar'] == $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>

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
                    <div class="section-card">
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
                    <div class="section-card">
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
                            <label class="typecho-label" for="siteToolboxName">工具箱名称</label>
                            <input type="text" id="siteToolboxName" name="siteToolboxName" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteToolboxName']); ?>">
                            <label class="typecho-label" for="siteToolboxDesc">描述</label>
                            <input type="text" id="siteToolboxDesc" name="siteToolboxDesc" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteToolboxDesc']); ?>">
                            <label class="typecho-label" for="siteToolboxLink">链接</label>
                            <input type="text" id="siteToolboxLink" name="siteToolboxLink" class="text w-100"
                                   value="<?php echo htmlspecialchars($config['siteToolboxLink']); ?>">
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
                    <div class="section-card">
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
                    <div class="section-card">
                    <h3>技能管理</h3>
                    <p class="description">主页技能展示区的单个图标，每个技能独立上传管理</p>

                    <?php
                    $skillsList = [];
                    if (file_exists($skillsFile)) $skillsList = json_decode(file_get_contents($skillsFile), true) ?: [];
                    ?>
                    <?php if (count($skillsList) > 0): ?>
                    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:1em" id="skillGrid">
                        <?php foreach ($skillsList as $s): ?>
                        <div style="display:flex;flex-direction:column;align-items:center;gap:4px;padding:10px;border:1px solid var(--item_hover_color);border-radius:8px;background:var(--item_bg_color);min-width:80px">
                            <?php if (!empty($s['icon'])): ?>
                            <img src="<?php echo htmlspecialchars($s['icon']); ?>" style="width:40px;height:40px;object-fit:contain">
                            <?php else: ?>
                            <div style="width:40px;height:40px;display:flex;align-items:center;justify-content:center;color:var(--gray);font-size:11px">无图</div>
                            <?php endif; ?>
                            <span style="font-size:12px;color:var(--main_text_color)"><?php echo htmlspecialchars($s['name']); ?></span>
                            <input type="hidden" name="skill_ids[]" class="skill-id" value="<?php echo htmlspecialchars($s['id']); ?>">
                            <button type="button" class="btn btn-s" style="font-size:11px;color:red;padding:2px 6px" onclick="if(confirm('确定删除「<?php echo htmlspecialchars(addslashes($s['name'])); ?>」吗？')){var f=document.getElementById('homepage-config-form');var i=document.createElement('input');i.type='hidden';i.name='delete_skill';i.value='<?php echo htmlspecialchars($s['id']); ?>';f.appendChild(i);f.submit()}">🗑 删除</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="skill_order" id="skillOrderInput" value="">
                    <button type="button" class="btn btn-s" onclick="saveSkillOrder()">📋 保存排序</button>
                    <?php else: ?>
                    <p style="color:var(--gray);font-size:0.9em">暂无技能，请在下方添加</p>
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
                        document.querySelectorAll('.skill-id').forEach(function(el){ ids.push(el.value); });
                        document.getElementById('skillOrderInput').value = ids.join(',');
                        document.getElementById('homepage-config-form').submit();
                    }
                    </script>
                    </div>
                    <div class="section-card">
                    <h3>背景设置</h3>
                    <label class="typecho-label">背景图片</label>
                    <input type="file" name="bg_image" accept="image/*" style="display:block;margin-bottom:0.5em">
                    <?php if (!empty($config['bgImage'])): ?>
                        <div style="margin-bottom:0.5em;display:flex;align-items:center;gap:1em">
                            <img src="<?php echo $config['bgImage']; ?>" style="max-width:180px;max-height:100px;border-radius:8px;object-fit:cover">
                            <label><input type="checkbox" name="clear_bg" value="1"> 清除背景图</label>
                        </div>
                    <?php endif; ?>
                    <label class="typecho-label" for="bgBlur">毛玻璃模糊强度 (px)</label>
                    <input type="number" id="bgBlur" name="bgBlur" min="0" max="50" step="1" class="text w-100"
                           value="<?php echo htmlspecialchars($config['bgBlur']); ?>" placeholder="0 = 关闭毛玻璃">
                    <label class="typecho-label" for="bgOverlayOpacity">遮罩不透明度 (0~1)</label>
                    <input type="text" id="bgOverlayOpacity" name="bgOverlayOpacity" class="text w-100"
                           value="<?php echo htmlspecialchars($config['bgOverlayOpacity']); ?>" placeholder="0.85">
                    <label class="typecho-label" for="themeColor">主题色</label>
                    <input type="color" id="themeColor" name="themeColor" class="text"
                           value="<?php echo empty($config['themeColor']) ? '#c07050' : htmlspecialchars($config['themeColor']); ?>"
                           style="width:60px;height:36px;padding:2px;cursor:pointer">
                    </div>
                    <div class="section-card">
                    <h3>高级设置</h3>
                    <label class="typecho-label" for="customHeadCode">自定义 Head 代码</label>
                    <textarea id="customHeadCode" name="customHeadCode" class="text w-100 mono"
                              rows="4"><?php echo htmlspecialchars($config['customHeadCode']); ?></textarea>

                    <label class="typecho-label" for="customCss">自定义 CSS</label>
                    <textarea id="customCss" name="customCss" class="text w-100 mono"
                              rows="6"><?php echo htmlspecialchars($config['customCss']); ?></textarea>
                    </div>

                    <input type="hidden" name="delete_site" id="deleteSiteInput" value="">

                    <div class="section-card" style="margin-top:2em">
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
                                    <button type="button" class="btn btn-sm"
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

                    <div class="section-card">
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
                                    <button type="button" class="btn btn-sm"
                                            style="border:1px solid var(--border);color:var(--text);background:none;cursor:pointer;padding:0.2em 0.6em;border-radius:3px;font-size:0.85em"
                                            onclick="var s=document.getElementById('editAlbumSlug');s.value='<?php echo $a['slug']; ?>';s.options[s.selectedIndex=Array.from(s.options).findIndex(function(o){return o.value==='<?php echo $a['slug']; ?>'})];document.getElementById('editAlbumDesc').value='<?php echo htmlspecialchars(addslashes($a['desc'])); ?>';document.getElementById('editAlbumDate').value='<?php echo $a['date']; ?>';document.getElementById('editAlbumSection').scrollIntoView({behavior:'smooth'})">编辑</button>
                                    <button type="button" class="btn btn-sm"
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
                    .gpca{display:flex;flex-direction:column;align-items:center;gap:0.3em;cursor:pointer;background:var(--item_bg_color);border:1px solid var(--border);border-radius:6px;padding:0.5em;text-align:center;font-size:0.82em;transition:border-color .15s}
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
                    <div class="section-card">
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
                            <td><button type="button" class="btn btn-s" style="color:red"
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
                    </div>

                    <div class="section-card">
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
                                    <a href="javascript:void(0)" onclick="var i=this.parentNode.parentNode.querySelector('input[type=text]');i.value='';i.form.submit()" style="font-size:0.82em;color:red;text-decoration:none">清除</a>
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
                                    <a href="javascript:void(0)" onclick="var i=this.parentNode.parentNode.querySelector('input[type=text]');i.value='';i.form.submit()" style="font-size:0.82em;color:red;text-decoration:none">清除</a>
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

                    <p style="text-align:center">
                        <button type="submit" class="btn primary"><?php _e('保存设置'); ?></button>
                    </p>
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
