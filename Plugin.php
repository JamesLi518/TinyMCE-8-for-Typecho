<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 专为 Typecho 1.3.0 开发的 TinyMCE 8 编辑器
 * 支持：本地/CDN切换、附件接管、暗黑模式、工具栏预设、Markdown 状态自动检测
 *
 * @package TinyMCE8
 * @author JamesLi
 * @version 1.1.0
 * @link https://jamesjie.com
 */
class TinyMCE8_Plugin implements Typecho_Plugin_Interface
{
    public static function activate()
    {
        Typecho_Plugin::factory('admin/write-post.php')->richEditor = array('TinyMCE8_Plugin', 'render');
        Typecho_Plugin::factory('admin/write-page.php')->richEditor = array('TinyMCE8_Plugin', 'render');

        if (self::isMarkdownEnabled()) {
            return _t('TinyMCE 8 插件已激活！检测到当前账号已开启 Markdown 解析，建议前往“个人设置 → 撰写设置”关闭后再使用，并可进入插件“设置”自定义功能。');
        }

        return _t('TinyMCE 8 插件已激活！请进入“设置”自定义功能。');
    }

    public static function deactivate()
    {
        return _t('插件已禁用。');
    }

    /**
     * 检测当前用户是否开启了 Typecho 原生 Markdown 解析
     */
    private static function isMarkdownEnabled()
    {
        try {
            return !empty(Helper::options()->markdown);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * 获取个人设置中“撰写设置”区块的链接
     */
    private static function getProfileWritingUrl()
    {
        return rtrim(Helper::options()->adminUrl, '/') . '/profile.php#writing-option';
    }

    /**
     * 插件配置面板
     */
    public static function config(Typecho_Widget_Helper_Form $form)
    {
        // 自动检测 Markdown 解析状态并在插件设置页面提示
        $profileUrl = htmlspecialchars(self::getProfileWritingUrl(), ENT_QUOTES, 'UTF-8');
        if (self::isMarkdownEnabled()) {
            $mdNotice = new Typecho_Widget_Helper_Layout('div', array(
                'class' => 'message notice',
                'style' => 'margin-bottom: 16px; line-height: 1.6;'
            ));
            $mdNotice->html(
                '<strong>' . _t('检测到当前账号已开启 Markdown 解析：') . '</strong>'
                . _t('TinyMCE 8 输出原生 HTML 内容，保持开启 Markdown 解析可能导致前台文章排版错乱。请前往 ')
                . '<a href="' . $profileUrl . '">' . _t('个人设置 → 撰写设置') . '</a>'
                . _t(' 将「使用 Markdown 语法编辑和解析内容」切换为 <strong>关闭</strong>。')
            );
            $form->addItem($mdNotice);
        } else {
            $mdOk = new Typecho_Widget_Helper_Layout('div', array(
                'class' => 'message success',
                'style' => 'margin-bottom: 16px; line-height: 1.6;'
            ));
            $mdOk->html(
                '<strong>' . _t('环境检测正常：') . '</strong>'
                . _t('当前账号已关闭 Markdown 解析，可正常使用 TinyMCE 8 富文本编辑器。')
            );
            $form->addItem($mdOk);
        }

        // 1. 编辑器高度
        $editorHeight = new Typecho_Widget_Helper_Form_Element_Text('editorHeight', NULL, '600', _t('编辑器高度'), _t('请输入纯数字，默认为 600。'));
        $form->addInput($editorHeight);

        // 2. 资源加载方式
        $loadType = new Typecho_Widget_Helper_Form_Element_Radio('loadType',
            array('local' => _t('本地资源 (tinymce目录)'), 'cdn' => _t('云端 CDN (Unpkg)')),
            'local', _t('资源加载方式'), _t('若服务器带宽低建议选CDN；若网络环境不佳选本地。'));
        $form->addInput($loadType);

        // 3. 菜单栏开关
        $menubarToggle = new Typecho_Widget_Helper_Form_Element_Radio('menubarToggle',
            array('true' => _t('显示'), 'false' => _t('隐藏')),
            'true', _t('显示菜单栏'), _t('是否显示编辑器顶部的“文件、编辑、视图”等菜单。'));
        $form->addInput($menubarToggle);

        // 4. 外观皮肤
        $editorTheme = new Typecho_Widget_Helper_Form_Element_Select('editorTheme',
            array('oxide' => _t('明亮模式'), 'oxide-dark' => _t('暗黑模式')),
            'oxide', _t('编辑器皮肤'), _t('切换编辑器的视觉风格。'));
        $form->addInput($editorTheme);

        // 5. 工具栏预设
        $toolbarStyle = new Typecho_Widget_Helper_Form_Element_Select('toolbarStyle',
            array(
                'basic' => _t('极简模式 (仅基础格式)'),
                'standard' => _t('标准模式 (常用功能)'),
                'full' => _t('全功能模式 (含表格、媒体等)')
            ), 'standard', _t('工具栏预设'), _t('根据您的写作习惯选择工具栏复杂度。'));
        $form->addInput($toolbarStyle);
    }

    public static function personalConfig(Typecho_Widget_Helper_Form $form) {}

    /**
     * 渲染并注入编辑器
     */
    public static function render($post = null)
    {
        // 读取保存的配置
        $options = Helper::options();
        $settings = $options->plugin('TinyMCE8');

        // 校验并规范化配置项
        $editorHeight = intval($settings->editorHeight);
        if ($editorHeight < 200) {
            $editorHeight = 600;
        }
        $menubar = ($settings->menubarToggle === 'false') ? false : true;

        // 处理加载路径
        $pluginUrl = rtrim($options->pluginUrl, '/') . '/TinyMCE8';
        $coreScript = ($settings->loadType === 'cdn')
            ? 'https://unpkg.com/tinymce@8.4.0/tinymce.min.js'
            : $pluginUrl . '/tinymce/tinymce.min.js';

        // 处理工具栏预设
        $toolbarConfig = 'undo redo | blocks | bold italic underline | forecolor backcolor | alignleft aligncenter alignright | link image | removeformat';
        if ($settings->toolbarStyle === 'basic') {
            $toolbarConfig = 'undo redo | bold italic | link image | removeformat';
        } elseif ($settings->toolbarStyle === 'full') {
            $toolbarConfig = 'undo redo | blocks | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | table media charmap | fullscreen code help';
        }

        // 处理皮肤
        $skin = ($settings->editorTheme === 'oxide-dark') ? 'oxide-dark' : 'oxide';
        $contentCss = ($skin === 'oxide-dark') ? 'dark' : 'default';

        // 检测当前账号是否开启了 Markdown 解析
        $isMarkdownEnabled = self::isMarkdownEnabled();
        $profileUrl = self::getProfileWritingUrl();

        $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
?>
<style>
body.preview .tox-tinymce,
body.preview .tox-tinymce-aux,
body.preview .tinymce8-md-notice,
body.fullscreen .tinymce8-md-notice {
    display: none !important;
}
.tinymce8-md-notice {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin: 0 0 12px 0;
    padding: 10px 14px;
    border-radius: 4px;
    background: #fff6bf;
    border: 1px solid #f0dc82;
    color: #8a6d3b;
    line-height: 1.5;
    font-size: 13px;
}
.tinymce8-md-notice a {
    color: #6d5324;
    font-weight: 600;
    text-decoration: underline;
}
.tinymce8-md-notice-close {
    background: transparent;
    border: 0;
    color: inherit;
    cursor: pointer;
    font-size: 18px;
    line-height: 1;
    padding: 0 4px;
    flex-shrink: 0;
}
</style>
<script src="<?php echo htmlspecialchars($coreScript, ENT_QUOTES, 'UTF-8'); ?>"></script>
<script>
(function () {
    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function initTinyMCE8($) {
        // 1. 隐藏默认元素
        ['wmd-button-bar', 'wmd-preview'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.style.display = 'none';
        });

        var textEl = document.getElementById('text');
        if (!textEl) return;

        var $text = $ ? $(textEl) : null;
        var $form = $text ? $text.closest('form') : null;

        // 2. 补齐被 richEditor 跳过加载的 editor-js.php 基础事件，确保预览/自动保存/离开提醒生效
        if ($text && $form && $form.length) {
            $text.on('change', function (e) {
                e.preventDefault();
                e.stopPropagation();
            }).on('input', function () {
                $form.trigger('write');
            });

            $form.on('submit', function () {
                var ed = window.tinymce && window.tinymce.get('text');
                if (ed) ed.save();
            });
        }

        // 3. 在 Typecho.savePost（含自动保存与“预览文章”保存前回调）执行前同步编辑器内容
        window.Typecho = window.Typecho || {};
        if (typeof window.Typecho.savePost === 'function' && !window.Typecho.savePost.__tinymce8Wrapped) {
            var origSavePost = window.Typecho.savePost;
            window.Typecho.savePost = function (cb) {
                var ed = window.tinymce && window.tinymce.get('text');
                if (ed) ed.save();
                return origSavePost.call(this, cb);
            };
            window.Typecho.savePost.__tinymce8Wrapped = true;
        }

        var initialized = false;
        var lastContent = '';

        function syncEditorContent(ed, markDirty) {
            if (!ed) return;
            var current = ed.save();
            if (!initialized || !markDirty) return;
            if (current !== lastContent) {
                lastContent = current;
                if ($form && $form.length) {
                    $form.trigger('write');
                }
            }
        }

        // 点击“预览文章 / 预览页面”前（捕获阶段，先于 write-js.php 的 click 回调执行）确保最新内容已同步，并退出 TinyMCE 全屏避免遮挡预览顶栏
        var btnPreview = document.getElementById('btn-preview');
        if (btnPreview) {
            btnPreview.addEventListener('click', function () {
                var ed = window.tinymce && window.tinymce.get('text');
                if (!ed) return;
                syncEditorContent(ed, true);
                if (ed.plugins && ed.plugins.fullscreen && typeof ed.plugins.fullscreen.isFullscreen === 'function' && ed.plugins.fullscreen.isFullscreen()) {
                    ed.execCommand('mceFullScreen');
                }
            }, true);
        }

        // 4. 初始化 TinyMCE 8
        if (typeof window.tinymce !== 'undefined') {
            window.tinymce.init({
                selector: '#text',
                license_key: 'gpl',
                height: <?php echo $editorHeight; ?>,
                menubar: <?php echo $menubar ? 'true' : 'false'; ?>,
                promotion: false,
                branding: false,
                skin: <?php echo json_encode($skin, $jsonFlags); ?>,
                content_css: <?php echo json_encode($contentCss, $jsonFlags); ?>,
                language: 'zh_CN',
                language_url: <?php echo json_encode($pluginUrl . '/langs/zh_CN.js', $jsonFlags); ?>,

                plugins: [
                    'advlist', 'autolink', 'lists', 'link', 'image', 'charmap', 'preview', 'anchor',
                    'searchreplace', 'visualblocks', 'code', 'fullscreen',
                    'insertdatetime', 'media', 'table', 'help', 'wordcount'
                ],

                toolbar: <?php echo json_encode($toolbarConfig, $jsonFlags); ?>,

                content_style: 'body { font-family: -apple-system, system-ui, sans-serif; font-size: 16px; line-height: 1.6; padding: 20px; }',

                paste_data_images: false, // 强制走附件系统

                setup: function (editor) {
                    editor.on('init', function () {
                        lastContent = editor.getContent();
                        initialized = true;
                    });

                    editor.on('input change Undo Redo Paste Cut ExecCommand blur', function () {
                        syncEditorContent(editor, true);
                    });

                    editor.on('SetContent', function (e) {
                        if (e && e.initial) return;
                        syncEditorContent(editor, true);
                    });
                }
            });
        }

        // 5. 接管附件点击事件
        window.Typecho.insertFileToEditor = function (file, url, isImage) {
            var safeFile = escapeHtml(file);
            var safeUrl = escapeHtml(url);
            var html = isImage
                ? '<img src="' + safeUrl + '" alt="' + safeFile + '" style="max-width: 100%; height: auto;" />'
                : '<a href="' + safeUrl + '" target="_blank">' + safeFile + '</a>';

            var editor = window.tinymce && window.tinymce.get('text');
            if (editor) {
                editor.insertContent(html);
                syncEditorContent(editor, true);
            } else if (textEl) {
                textEl.value += html;
                if ($form && $form.length) {
                    $form.trigger('write');
                }
            }
        };
    }

    if (typeof window.jQuery !== 'undefined') {
        window.jQuery(document).ready(initTinyMCE8);
    } else {
        document.addEventListener('DOMContentLoaded', function () {
            initTinyMCE8(window.jQuery);
        });
    }

<?php if ($isMarkdownEnabled): ?>
    // 6. 自动检测 Markdown 解析开启状态：优先使用 AdminBeautify 横幅通知 API，否则回退为原生可关闭提示条
    (function () {
        var abShown = false;
        var fallbackEl = null;
        var noticeMessage = <?php echo json_encode(_t('TinyMCE 8 提示：检测到当前账号已开启 Markdown 解析，建议前往「个人设置 → 撰写设置」关闭，以避免前台文章排版错乱。'), $jsonFlags); ?>;
        var profileUrl = <?php echo json_encode($profileUrl, $jsonFlags); ?>;

        function tryAbNotice() {
            if (abShown) return true;
            if (window.AdminBeautify && typeof window.AdminBeautify.showNotice === 'function') {
                abShown = true;
                if (fallbackEl && fallbackEl.parentNode) {
                    fallbackEl.parentNode.removeChild(fallbackEl);
                    fallbackEl = null;
                }
                window.AdminBeautify.showNotice(noticeMessage, 'warn', 0);
                return true;
            }
            return false;
        }

        function showFallbackNotice() {
            if (abShown || fallbackEl) return;
            var textEl = document.getElementById('text');
            if (!textEl || !textEl.parentNode || !textEl.parentNode.parentNode) return;

            var bar = document.createElement('div');
            bar.className = 'tinymce8-md-notice';
            bar.setAttribute('role', 'alert');

            var content = document.createElement('span');
            content.appendChild(document.createTextNode('⚠️ 检测到当前账号已开启 Markdown 解析，TinyMCE 8 输出原生 HTML，建议前往 '));

            var link = document.createElement('a');
            link.href = profileUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = '个人设置 → 撰写设置';
            content.appendChild(link);

            content.appendChild(document.createTextNode(' 关闭 Markdown，避免前台排版错乱。'));

            var closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'tinymce8-md-notice-close';
            closeBtn.setAttribute('aria-label', '关闭提示');
            closeBtn.textContent = '×';
            closeBtn.addEventListener('click', function () {
                if (bar.parentNode) bar.parentNode.removeChild(bar);
                fallbackEl = null;
            });

            bar.appendChild(content);
            bar.appendChild(closeBtn);
            textEl.parentNode.parentNode.insertBefore(bar, textEl.parentNode);
            fallbackEl = bar;
        }

        function scheduleCheck() {
            if (!tryAbNotice()) {
                setTimeout(function () {
                    if (!tryAbNotice()) {
                        showFallbackNotice();
                    }
                }, 300);
            }
        }

        if (document.readyState !== 'loading') {
            if (!tryAbNotice()) {
                document.addEventListener('ab:pageload', tryAbNotice, { once: true });
                scheduleCheck();
            }
        } else {
            document.addEventListener('ab:pageload', tryAbNotice, { once: true });
            document.addEventListener('DOMContentLoaded', scheduleCheck, { once: true });
        }
    })();
<?php endif; ?>
})();
</script>
<?php
    }
}
