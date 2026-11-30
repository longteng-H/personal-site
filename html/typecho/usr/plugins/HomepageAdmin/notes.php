<?php

$dataDir = \TypechoPlugin\HomepageAdmin\Plugin::dataDir();
$notesDir = $dataDir . '/notes';
$currentUrl = $request->getRequestUrl();
$token = $security->getToken($currentUrl);

$notesConfig = [];
$notesConfigFile = $notesDir . '/config.json';
if (file_exists($notesConfigFile)) {
    $notesConfig = json_decode(file_get_contents($notesConfigFile), true) ?: [];
}

// Handle POST
if ($request->isPost()) {
    $security->protect();
    $action = $request->get('action', '');

    // Delete quote file
    if ($action === 'delete_file') {
        $file = $request->get('file', '');
        if (preg_match('/^[a-zA-Z0-9_-]+\.json$/', $file) && $file !== 'config.json') {
            $filepath = $notesDir . '/' . $file;
            if (file_exists($filepath)) {
                unlink($filepath);
                \Widget\Notice::alloc()->set(_t('语录文件已删除'), 'success');
            }
        }
        $response->redirect($currentUrl);
    }

    // Save quote file content
    if ($action === 'save_quotes') {
        $file = $request->get('file', '');
        $quotesText = $request->get('quotes', '');
        $quotes = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r\n", "\n", $quotesText))), function ($q) {
            return $q !== '';
        }));
        if ($file !== '' && preg_match('/^[a-zA-Z0-9_-]+\.json$/', $file)) {
            file_put_contents($notesDir . '/' . $file, json_encode($quotes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            \Widget\Notice::alloc()->set(_t('语录已保存'), 'success');
        }
        $response->goBack();
    }

    // Create new quote file
    if ($action === 'create_file') {
        $newFile = $request->get('new_file', '');
        if ($newFile !== '' && preg_match('/^[a-zA-Z0-9_-]+$/', $newFile)) {
            $filename = $newFile . '.json';
            $filepath = $notesDir . '/' . $filename;
            if (!file_exists($filepath)) {
                $initial = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r\n", "\n", $request->get('initial_quotes', '')))), function ($q) {
                    return $q !== '';
                }));
                file_put_contents($filepath, json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                \Widget\Notice::alloc()->set(_t('语录文件已创建'), 'success');
            } else {
                \Widget\Notice::alloc()->set(_t('文件已存在'), 'error');
            }
        }
        $response->goBack();
    }
}

$quoteFiles = [];
if (is_dir($notesDir)) {
    foreach (glob($notesDir . '/*.json') as $f) {
        $bn = basename($f);
        if ($bn === 'config.json') continue;
        $content = json_decode(file_get_contents($f), true);
        $quoteFiles[] = [
            'name' => $bn,
            'count' => is_array($content) ? count($content) : 0,
        ];
    }
}

$editFile = $request->get('file', '');
$editQuotes = [];
if ($editFile) {
    $names = array_column($quoteFiles, 'name');
    if (in_array($editFile, $names)) {
        $content = json_decode(file_get_contents($notesDir . '/' . $editFile), true);
        $editQuotes = is_array($content) ? $content : [];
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
.crud-card { background:var(--bg); border:1px solid var(--border); border-radius:6px; padding:1.5em; margin-top:1.5em }
.crud-card h3 { margin:0 0 1em 0; color:var(--primary); font-size:1.05em }
.crud-card .typecho-label { display:block; font-weight:600; margin-top:0.8em }
.crud-card .typecho-label:first-of-type { margin-top:0 }
.crud-card .text, .crud-card select.text, .crud-card textarea.text { margin-top:0.2em; border:1px solid var(--border); border-radius:4px; padding:0.5em 0.8em; transition:border-color .2s,box-shadow .2s }
.crud-card select.text { padding-top:0.4em; padding-bottom:0.45em }
.crud-card .text:focus { border-color:var(--primary); box-shadow:0 0 0 2px rgba(66,133,244,0.15); outline:none }
.crud-card .description { color:var(--gray); font-size:0.88em; margin-top:0.3em }
.crud-card .btn.primary { padding:0.5em 1.5em; border-radius:4px; transition:opacity .2s }
.crud-card .btn.primary:hover { opacity:0.85 }
.crud-card .btn-sm { padding:0.3em 1em; font-size:0.9em; border-radius:3px; text-decoration:none }
.message { background:color-mix(in srgb, var(--gray) 8%, transparent); border-radius:4px; padding:1em }
.badge-active { display:inline-block; padding:0.15em 0.6em; border-radius:3px; font-size:0.85em; font-weight:600; background:color-mix(in srgb, var(--primary) 12%, transparent); color:var(--primary) }
.info-table { width:100% }
.info-table td { padding:0.5em 0 }
.info-table td:first-child { font-weight:600; color:var(--gray); width:100px }
</style>
<main class="main">
    <div class="body container">
        <div class="typecho-page-title">
            <h2>语录管理</h2>
        </div>
        <div class="row typecho-page-main" role="form">
            <div class="col-mb-12 col-tb-8 col-tb-offset-2">

                <?php if (count($quoteFiles) > 0): ?>
                <div class="crud-table">
                    <table class="typecho-table">
                        <thead>
                            <tr>
                                <th>文件名</th>
                                <th style="width:100px">语录数</th>
                                <th style="width:120px">状态</th>
                                <th style="width:160px">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $activeFile = $notesConfig['active'] ?? ''; ?>
                            <?php foreach ($quoteFiles as $qf): ?>
                            <tr>
                                <td><code><?php echo $qf['name']; ?></code></td>
                                <td><?php echo $qf['count']; ?> 条</td>
                                <td><?php echo $qf['name'] === $activeFile ? '<span class="badge-active">当前使用</span>' : ''; ?></td>
                                <td>
                                    <a href="?file=<?php echo $qf['name']; ?>" class="btn btn-sm" style="border:1px solid var(--border);color:var(--text)">编辑</a>
                                    <form method="post" action="<?php echo $currentUrl; ?>" style="display:inline" onsubmit="return confirm('确定删除「<?php echo $qf['name']; ?>」吗？')">
                                        <input type="hidden" name="_" value="<?php echo $token; ?>">
                                        <input type="hidden" name="action" value="delete_file">
                                        <input type="hidden" name="file" value="<?php echo $qf['name']; ?>">
                                        <button type="submit" class="btn btn-sm btn-warn" style="border:1px solid">删除</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p class="message" style="text-align:center">暂无语录文件，请在下方创建</p>
                <?php endif; ?>

                <?php if ($editFile): ?>
                <div class="crud-card">
                <h3>✏️ 编辑：<code><?php echo $editFile; ?></code></h3>
                <p class="description">每行一条语录，保存后将覆盖原文件</p>
                <form method="post" action="<?php echo $currentUrl; ?>">
                    <input type="hidden" name="_" value="<?php echo $token; ?>">
                    <input type="hidden" name="action" value="save_quotes">
                    <input type="hidden" name="file" value="<?php echo $editFile; ?>">
                    <textarea name="quotes" class="text w-100 mono" rows="15"><?php
                        echo htmlspecialchars(implode("\n", $editQuotes));
                    ?></textarea>
                    <p style="margin-top:1em">
                        <button type="submit" class="btn primary">保存语录</button>
                        <a href="<?php echo $currentUrl; ?>" class="btn btn-sm" style="border:1px solid var(--border);color:var(--text);margin-left:0.5em">返回列表</a>
                    </p>
                </form>
                </div>
                <?php endif; ?>

                <div class="crud-card">
                <h3>➕ 创建新语录文件</h3>
                <form method="post" action="<?php echo $currentUrl; ?>">
                    <input type="hidden" name="_" value="<?php echo $token; ?>">
                    <input type="hidden" name="action" value="create_file">
                    <label class="typecho-label" for="new_file">文件名（不含扩展名）</label>
                    <input type="text" id="new_file" name="new_file" class="text w-40" required
                           placeholder="例如：my-quotes">
                    <label class="typecho-label" for="initial_quotes">初始语录（每行一条）</label>
                    <textarea id="initial_quotes" name="initial_quotes" class="text w-100" rows="5"
                              placeholder="每条语录占一行"></textarea>
                    <p style="margin-top:1em">
                        <button type="submit" class="btn primary">创建</button>
                    </p>
                </form>
                </div>

                <div class="crud-card">
                <h3>📋 语录状态</h3>
                <p class="description">生效的语录文件和打字速度在「基本配置」面板中设置</p>
                <table class="info-table">
                    <tr>
                        <td>当前文件</td>
                        <td><code><?php echo htmlspecialchars($notesConfig['active'] ?? '未设置'); ?></code></td>
                    </tr>
                    <tr>
                        <td>打字速度</td>
                        <td><?php echo htmlspecialchars($notesConfig['speed'] ?? '未设置'); ?> 毫秒/字</td>
                    </tr>
                </table>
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
