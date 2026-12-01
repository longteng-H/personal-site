<?php

$dataDir = \TypechoPlugin\HomepageAdmin\Plugin::dataDir();
$sitesDir = $dataDir . '/sites';
$currentUrl = $request->getRequestUrl();
$token = $security->getToken($currentUrl);

// Handle POST
if ($request->isPost()) {
    $security->protect();
    $delete = $request->get('delete', '');
    if ($delete !== '' && !preg_match('/^[a-zA-Z0-9\x{4e00}-\x{9fa5}-]+$/u', $delete)) {
        $delete = '';
    }
    if ($delete !== '') {
        $target = $sitesDir . '/' . $delete;
        if (is_dir($target)) {
            array_map('unlink', glob($target . '/*'));
            @rmdir($target);
        }
        \Widget\Notice::alloc()->set(_t('站点链接已删除'), 'success');
        $response->redirect($currentUrl);
    }
    $name = trim($request->get('name', ''));
    $url = trim($request->get('url', ''));
    $edit = trim($request->get('edit', ''));
    if ($name === '' || $url === '') {
        \Widget\Notice::alloc()->set(_t('名称和链接不能为空'), 'error');
        $response->goBack();
    }
    $slug = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}-]/u', '', $name);
    $slug = $slug ?: 'site-' . uniqid();
    $targetDir = $sitesDir . '/' . $slug;
    if ($edit !== '' && is_dir($sitesDir . '/' . $edit)) {
        $targetDir = $sitesDir . '/' . $edit;
    }
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    /* 图标：支持 ico / svg / png / jpg / webp / gif；与社交链接面板保持同一套规则 */
    if ($request->get('del_icon', '') !== '') {
        foreach (glob($targetDir . '/icon.*') as $old) {
            @unlink($old);
        }
        \Widget\Notice::alloc()->set(_t('图标已移除'), 'success');
    }
    if (isset($_FILES['site_icon']) && $_FILES['site_icon']['error'] === UPLOAD_ERR_OK) {
        $iconExt = strtolower(pathinfo($_FILES['site_icon']['name'], PATHINFO_EXTENSION));
        if (!in_array($iconExt, ['ico', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'gif'], true)) {
            \Widget\Notice::alloc()->set(_t('图标格式不支持：仅限 ico / svg / png / jpg / webp / gif'), 'error');
        } elseif ($_FILES['site_icon']['size'] > 512 * 1024) {
            \Widget\Notice::alloc()->set(_t('图标文件过大：请控制在 512KB 以内'), 'error');
        } else {
            foreach (glob($targetDir . '/icon.*') as $old) {
                @unlink($old);
            }
            if (@move_uploaded_file($_FILES['site_icon']['tmp_name'], $targetDir . '/icon.' . $iconExt)) {
                \Widget\Notice::alloc()->set(_t('图标已上传'), 'success');
            } else {
                \Widget\Notice::alloc()->set(_t('图标写入失败，请检查 data/sites 目录权限'), 'error');
            }
        }
    }

    file_put_contents($targetDir . '/info.json', json_encode(['name' => $name, 'url' => $url], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    \Widget\Notice::alloc()->set(_t('站点链接已保存'), 'success');
    $response->goBack();
}

$sites = [];
if (is_dir($sitesDir)) {
    foreach (glob($sitesDir . '/*', GLOB_ONLYDIR) as $dir) {
        $slug = basename($dir);
        $infoFile = $dir . '/info.json';
        if (file_exists($infoFile)) {
            $info = json_decode(file_get_contents($infoFile), true);
            $icon = '';
            foreach (['ico', 'svg', 'png', 'webp', 'jpg', 'jpeg', 'gif'] as $ext) {
                if (file_exists($dir . '/icon.' . $ext)) {
                    $icon = 'icon.' . $ext;
                    break;
                }
            }
            $sites[] = ['slug' => $slug, 'name' => $info['name'] ?? '', 'url' => $info['url'] ?? '', 'icon' => $icon];
        }
    }
}

// 编辑模式：加载待编辑项
$editSlug = '';
$editName = '';
$editUrl = '';
$edit = $request->get('edit', '');
if ($edit !== '') {
    foreach ($sites as $s) {
        if ($s['slug'] === $edit) {
            $editSlug = $s['slug'];
            $editName = $s['name'];
            $editUrl = $s['url'];
            break;
        }
    }
}

include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'header.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'menu.php';
?>
<style>
/* Typecho 后台自身没有定义这几个变量（原有的卡片/表格因此是透明、无边框的），这里补齐 */
main.main { --primary:#467B96; --bg:#ffffff; --border:#e3e5e8; --text:#333333; --gray:#8a8f98 }
.crud-table { background:var(--bg); border:1px solid var(--border); border-radius:6px; overflow:hidden }
.crud-table table { margin:0 }
.crud-table thead th { background:color-mix(in srgb, var(--primary) 8%, transparent); font-weight:600; font-size:0.9em; text-transform:uppercase; letter-spacing:0.3px; padding:0.8em 1em }
.crud-table tbody tr:hover { background:color-mix(in srgb, var(--primary) 4%, transparent) }
.crud-table tbody td { padding:0.6em 1em; vertical-align:middle }
.crud-table code { font-size:0.88em }
.crud-table .btn-sm { padding:0.25em 0.8em; font-size:0.85em; border-radius:3px; text-decoration:none; transition:opacity .2s }
.crud-table .btn-sm:hover { opacity:0.8 }
.crud-table .btn-warn { color:#d32f2f !important; border:1px solid #d32f2f !important; background:#fff !important }
.crud-table .btn-warn:hover { background:#d32f2f !important; color:#fff !important }
.hp-mini-icon { display:inline-flex; align-items:center; justify-content:center; width:24px; height:24px }
.hp-mini-icon svg { width:24px; height:24px; fill:currentColor; color:#4a515b }
.hp-mini-icon svg img { width:24px; height:24px }
.hp-mini-icon-lg { width:36px; height:36px; border:1px solid var(--border); border-radius:6px; padding:3px; background:#fff }
.hp-mini-icon-lg svg { width:28px; height:28px; fill:currentColor; color:#333 }
.crud-card { background:var(--bg); border:1px solid var(--border); border-radius:6px; padding:1.5em }
.crud-card h3 { margin:0 0 1em 0; color:var(--primary); font-size:1.05em }
.crud-card .typecho-label { display:block; font-weight:600; margin-top:0.8em }
.crud-card .typecho-label:first-of-type { margin-top:0 }
.crud-card .text { margin-top:0.2em; border:1px solid var(--border); border-radius:4px; padding:0.5em 0.8em; transition:border-color .2s,box-shadow .2s }
.crud-card .text:focus { border-color:var(--primary); box-shadow:0 0 0 2px rgba(66,133,244,0.15); outline:none }
.crud-card .description { color:var(--gray); font-size:0.88em; margin-top:0.3em }
.crud-card .btn.primary { padding:0.5em 1.5em; border-radius:4px; transition:opacity .2s }
.crud-card .btn.primary:hover { opacity:0.85 }
.crud-card .btn-sm { padding:0.3em 1em; font-size:0.9em; border-radius:3px; text-decoration:none }
.message { background:color-mix(in srgb, var(--gray) 8%, transparent); border-radius:4px; padding:1em }
</style>
<main class="main">
    <div class="body container">
        <div class="typecho-page-title">
            <h2>站点链接管理</h2>
        </div>
        <div class="row typecho-page-main" role="form">
            <div class="col-mb-12 col-tb-8 col-tb-offset-2">

                <?php if (count($sites) > 0): ?>
                <div class="crud-table">
                    <table class="typecho-table">
                        <thead>
                            <tr>
                                <th style="width:50px">图标</th>
                                <th>名称</th>
                                <th>链接</th>
                                <th style="width:100px">标识</th>
                                <th style="width:160px">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sites as $s): ?>
                            <tr>
                                <td><?php
                                    if (!$s['icon']) {
                                        echo '<span style="color:var(--gray);font-size:0.85em">无</span>';
                                    } elseif (strtolower(substr($s['icon'], -4)) === '.svg') {
                                        $svgRaw = @file_get_contents($sitesDir . '/' . $s['slug'] . '/' . $s['icon']);
                                        echo '<span class="hp-mini-icon">' . $svgRaw . '</span>';
                                    } else {
                                        echo '<img src="../../data/sites/' . $s['slug'] . '/' . $s['icon']
                                            . '" style="width:24px;height:24px;object-fit:contain;border-radius:4px">';
                                    }
                                ?></td>
                                <td><strong><?php echo htmlspecialchars($s['name']); ?></strong></td>
                                <td><a href="<?php echo htmlspecialchars($s['url']); ?>" target="_blank" style="color:var(--primary)"><?php echo htmlspecialchars(mb_strimwidth($s['url'], 0, 50, '...')); ?></a></td>
                                <td><code><?php echo $s['slug']; ?></code></td>
                                <td>
                                    <a href="?edit=<?php echo $s['slug']; ?>" class="btn btn-sm" style="border:1px solid var(--border);color:var(--text)">编辑</a>
                                    <form method="post" action="<?php echo $currentUrl; ?>" style="display:inline" onsubmit="return confirm('确定删除「<?php echo htmlspecialchars($s['name']); ?>」吗？')">
                                        <input type="hidden" name="_" value="<?php echo $token; ?>">
                                        <input type="hidden" name="delete" value="<?php echo $s['slug']; ?>">
                                        <button type="submit" class="btn btn-sm btn-warn" style="border:1px solid">删除</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p class="message" style="text-align:center">暂无站点链接，请在下方添加</p>
                <?php endif; ?>

                <div class="crud-card" style="margin-top:1.5em">
                <h3><?php echo $editSlug ? '✏️ 编辑站点' : '➕ 添加站点'; ?></h3>
                <?php
                $curIcon = '';
                if ($editSlug) {
                    foreach (['ico', 'svg', 'png', 'webp', 'jpg', 'jpeg', 'gif'] as $ext) {
                        if (file_exists($sitesDir . '/' . $editSlug . '/icon.' . $ext)) {
                            $curIcon = 'icon.' . $ext;
                            break;
                        }
                    }
                }
                ?>
                <form method="post" action="<?php echo $currentUrl; ?>" enctype="multipart/form-data">
                    <input type="hidden" name="_" value="<?php echo $token; ?>">
                    <?php if ($editSlug): ?>
                    <input type="hidden" name="edit" value="<?php echo $editSlug; ?>">
                    <?php endif; ?>
                    <label class="typecho-label" for="name">名称</label>
                    <input type="text" id="name" name="name" class="text w-100" required
                           value="<?php echo htmlspecialchars($editName); ?>" placeholder="例如：Bilibili">
                    <label class="typecho-label" for="url">链接</label>
                    <input type="url" id="url" name="url" class="text w-100" required
                           value="<?php echo htmlspecialchars($editUrl); ?>" placeholder="例如：https://space.bilibili.com/123456">

                    <label class="typecho-label" for="site_icon">图标</label>
                    <?php if ($curIcon): ?>
                    <div style="display:flex;align-items:center;gap:.7em;margin:.3em 0 .5em">
                        <?php if (strtolower(substr($curIcon, -4)) === '.svg'):
                            $svgPrev = @file_get_contents($sitesDir . '/' . $editSlug . '/' . $curIcon); ?>
                        <span class="hp-mini-icon hp-mini-icon-lg"><?php echo $svgPrev; ?></span>
                        <?php else: ?>
                        <img src="<?php echo '../../data/sites/' . $editSlug . '/' . $curIcon; ?>"
                             style="width:36px;height:36px;object-fit:contain;border:1px solid var(--border);border-radius:6px;padding:3px;background:#fff">
                        <?php endif; ?>
                        <label style="font-size:.88em;color:#d32f2f;display:flex;align-items:center;gap:.35em;cursor:pointer">
                            <input type="checkbox" name="del_icon" value="1"> 移除现有图标
                        </label>
                    </div>
                    <?php endif; ?>
                    <input type="file" id="site_icon" name="site_icon"
                           accept=".ico,.svg,.png,.jpg,.jpeg,.webp,.gif,image/x-icon,image/svg+xml,image/png,image/jpeg,image/webp,image/gif"
                           style="margin-top:.2em">
                    <p class="description">支持 ICO / SVG / PNG / JPG / WEBP / GIF，建议正方形、单文件 ≤ 512KB。上传会覆盖旧图标。</p>

                    <p style="margin-top:1.2em">
                        <button type="submit" class="btn primary"><?php echo $editSlug ? '保存修改' : '添加'; ?></button>
                        <?php if ($editSlug): ?>
                        <a href="<?php echo $currentUrl; ?>" class="btn btn-sm" style="border:1px solid var(--border);color:var(--text);margin-left:0.5em">取消</a>
                        <?php endif; ?>
                    </p>
                </form>
                </div>
            </div>
        </div>
    </div>
</main>
<?php
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'copyright.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'common-js.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'form-js.php';
include __TYPECHO_ROOT_DIR__ . __TYPECHO_ADMIN_DIR__ . 'footer.php';
