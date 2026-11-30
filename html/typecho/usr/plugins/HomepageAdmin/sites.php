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
            foreach (['svg', 'png', 'ico', 'jpg', 'jpeg'] as $ext) {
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
.crud-table .btn-warn { color:#d32f2f; border:1px solid #d32f2f }
.crud-table .btn-warn:hover { background:#d32f2f; color:#fff }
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
                                <td><?php if ($s['icon']): ?><img src="<?php echo \Typecho\Common::url('data/sites/' . $s['slug'] . '/' . $s['icon'], $options->siteUrl); ?>" style="width:24px;height:24px;border-radius:4px"><?php endif; ?></td>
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
                <form method="post" action="<?php echo $currentUrl; ?>">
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
                    <p class="description">图标文件请手动上传到 <code>data/sites/<?php echo $editSlug ?: '目录名'; ?>/</code> 下，命名如 <code>icon.svg</code>、<code>icon.png</code></p>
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
