<?php

namespace TypechoPlugin\AAEditor;

use DOMDocument;
use DOMXPath;
use ReflectionClass;
use Typecho\Common;
use Typecho\Cookie;
use Typecho\Db;
use Typecho\Plugin;
use Typecho\Plugin\Exception;
use Utils\Helper;
use Widget\Contents;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

class Util
{
    static $manifest;
    private static $staticMap = [
        'https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css' => 'css/font-awesome.min.css',
        'https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-svg.js' => 'js/tex-svg.js',
        'https://cdn.jsdelivr.net/gh/highlightjs/cdn-release@11/build/highlight.min.js' => 'js/highlight.min.js',
        'https://cdn.jsdelivr.net/npm/html-to-md@0.8.5/dist/index.min.js' => 'js/html-to-md.min.js',
        'https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.css' => 'css/toastify.min.css',
        'https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.js' => 'js/toastify.min.js',
        'https://cdn.jsdelivr.net/npm/toastify-js@1.12.0/src/toastify.min.js' => 'js/toastify.min.js',
        'https://cdn.jsdelivr.net/npm/aplayer@1/dist/APlayer.min.js' => 'js/APlayer.min.js',
        'https://cdn.jsdelivr.net/npm/aplayer@1/dist/APlayer.min.css' => 'css/APlayer.min.css',
        'https://cdn.jsdelivr.net/npm/clipboard@2/dist/clipboard.min.js' => 'js/clipboard.min.js'

    ];

    /**
     * 输出 MathJax 初始化脚本，并为公式追加源码复制支持
     *
     * @param string $refreshScript
     * @return void
     * @throws Exception
     */
    private static function renderMathJaxSupport(string $refreshScript): void
    {
        ?>
        <style>
            mjx-container[data-aaeditor-tex-source] {
                cursor: text;
                position: relative;
            }

            mjx-container[data-aaeditor-tex-source][data-aaeditor-math-display="true"] {
                display: block;
                width: 100%;
                margin: 1em auto;
                text-align: center;
                overflow-x: auto;
                overflow-y: hidden;
            }

            mjx-container[data-aaeditor-tex-source] .aaeditor-math-source {
                position: absolute;
                inset: 0;
                display: block;
                padding: 0;
                overflow: hidden;
                clip: auto;
                white-space: pre-wrap;
                border: 0;
                pointer-events: none;
                user-select: text;
                color: transparent;
                background: transparent;
                font: 13px/1.6 Consolas, Monaco, monospace;
                text-align: left;
                z-index: 2;
                -webkit-text-fill-color: transparent;
            }

            mjx-container[data-aaeditor-tex-source][data-aaeditor-math-display="true"] .aaeditor-math-source {
                text-align: center;
            }

            mjx-container[data-aaeditor-tex-source] .aaeditor-math-source::selection {
                background: rgba(59, 130, 246, 0.35);
                color: transparent;
                -webkit-text-fill-color: transparent;
            }
        </style>
        <script>
            (function () {
                if (window.AAEditorMathSource) {
                    return;
                }

                const MATH_SELECTOR = 'mjx-container[data-aaeditor-tex-source]';

                function wrapMathSource(mathItem) {
                    const source = typeof mathItem?.math === 'string'
                        ? mathItem.math.trim()
                        : '';
                    if (!source) {
                        return '';
                    }
                    return mathItem.display
                        ? '$$\n' + source + '\n$$'
                        : '$' + source + '$';
                }

                function selectMathSource(container) {
                    const sourceElement = container.querySelector('.aaeditor-math-source');
                    if (!sourceElement) {
                        return;
                    }
                    const selection = window.getSelection();
                    if (!selection) {
                        return;
                    }
                    const range = document.createRange();
                    range.selectNodeContents(sourceElement);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }

                function getSelectedMathContainers(selection) {
                    if (!selection || !selection.rangeCount) {
                        return [];
                    }
                    const containers = new Set();
                    const addClosestContainer = (node) => {
                        const element = node instanceof Element
                            ? node
                            : node?.parentElement;
                        const container = element?.closest?.(MATH_SELECTOR);
                        if (container) {
                            containers.add(container);
                        }
                    };

                    addClosestContainer(selection.anchorNode);
                    addClosestContainer(selection.focusNode);

                    document.querySelectorAll(MATH_SELECTOR).forEach((container) => {
                        try {
                            if (selection.containsNode(container, true)) {
                                containers.add(container);
                            }
                        } catch (e) {
                        }
                    });

                    return Array.from(containers);
                }

                function bindCopyBridge() {
                    if (document.documentElement.hasAttribute('data-aaeditor-math-copy-bound')) {
                        return;
                    }
                    document.documentElement.setAttribute('data-aaeditor-math-copy-bound', 'true');

                    document.addEventListener('dblclick', (event) => {
                        const container = event.target instanceof Element
                            ? event.target.closest(MATH_SELECTOR)
                            : null;
                        if (!container) {
                            return;
                        }
                        selectMathSource(container);
                    });

                    document.addEventListener('copy', (event) => {
                        const selection = window.getSelection();
                        const containers = getSelectedMathContainers(selection);
                        if (!containers.length) {
                            return;
                        }

                        const wrappedSource = containers
                            .map((container) => container.dataset.aaeditorTexWrappedSource || '')
                            .filter(Boolean);

                        if (!wrappedSource.length) {
                            return;
                        }

                        const selectedText = selection ? selection.toString().trim() : '';
                        const plainSource = containers
                            .map((container) => container.dataset.aaeditorTexSource || '')
                            .filter(Boolean)
                            .join('\n\n');
                        const wrappedText = wrappedSource.join('\n\n');
                        const shouldOverrideCopy = !selectedText
                            || selectedText === plainSource
                            || selectedText === wrappedText
                            || selection?.anchorNode?.parentElement?.classList?.contains('aaeditor-math-source');

                        if (!shouldOverrideCopy) {
                            return;
                        }

                        event.preventDefault();
                        event.clipboardData.setData('text/plain', wrappedText);
                    }, true);
                }

                function enhance(root) {
                    const mathDocument = window.MathJax?.startup?.document;
                    if (!mathDocument || typeof mathDocument.getMathItemsWithin !== 'function') {
                        return;
                    }

                    const scope = root instanceof Element ? root : document;
                    mathDocument.getMathItemsWithin(scope).forEach((mathItem) => {
                        const container = mathItem?.typesetRoot;
                        const wrappedSource = wrapMathSource(mathItem);
                        if (!container || !wrappedSource) {
                            return;
                        }

                        container.dataset.aaeditorTexSource = (mathItem.math || '').trim();
                        container.dataset.aaeditorTexWrappedSource = wrappedSource;
                        container.dataset.aaeditorMathDisplay = mathItem.display ? 'true' : 'false';
                        container.setAttribute('title', '双击即可选中公式源码');

                        let sourceElement = null;
                        for (const child of container.children) {
                            if (child.classList?.contains('aaeditor-math-source')) {
                                sourceElement = child;
                            }
                        }

                        if (!sourceElement) {
                            sourceElement = document.createElement('span');
                            sourceElement.className = 'aaeditor-math-source';
                            sourceElement.setAttribute('aria-hidden', 'true');
                            container.appendChild(sourceElement);
                        }

                        sourceElement.textContent = wrappedSource;
                    });

                    bindCopyBridge();
                }

                window.AAEditorMathSource = {
                    enhance,
                    async typeset(root) {
                        const scope = root instanceof Element ? root : document.body;
                        if (!window.MathJax || typeof MathJax.typesetPromise !== 'function') {
                            return;
                        }
                        await MathJax.typesetPromise([scope]);
                        enhance(scope);
                    },
                };
            })();
        </script>
        <script>
            MathJax = {
                tex: {
                    inlineMath: [['$', '$']],
                    displayMath: [['$$', '$$']],
                    processEscapes: true,
                    processEnvironments: true,
                },
                options: {
                    skipHtmlTags: ['script', 'noscript', 'style', 'textarea', 'pre'],
                },
                startup: {
                    pageReady() {
                        return MathJax.startup.defaultPageReady().then(() => {
                            try {
                                window.AAEditorMathSource?.enhance(document);
                            } catch (e) {
                            }
                        });
                    },
                },
            };
        </script>
        <script id="MathJax-script" async
                src="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-svg.js'); ?>"></script>
        <script>
            <?php echo $refreshScript; ?>
        </script>
        <?php
    }

    /**
     * 激活插件
     * @return string
     */
    public static function activate(): string
    {
        // 添加公共内容
        Plugin::factory('\Widget\Archive')->footer = [__CLASS__, 'archiveFooter'];

        // 添加文章编辑选项
        Plugin::factory('admin/write-post.php')->richEditor = [__CLASS__, 'richEditor'];
        Plugin::factory('admin/write-page.php')->richEditor = [__CLASS__, 'richEditor'];
        Plugin::factory('admin/write-post.php')->option = [__CLASS__, 'fakeToolbar'];
        Plugin::factory('admin/write-page.php')->option = [__CLASS__, 'fakeToolbar'];
        Plugin::factory('admin/write-post.php')->bottom = [__CLASS__, 'editorFooter'];
        Plugin::factory('admin/write-page.php')->bottom = [__CLASS__, 'editorFooter'];

        // 内容替换处理
        Plugin::factory('\Widget\Base\Contents')->markdown = [__CLASS__, 'markdown'];
        Plugin::factory('\Widget\Base\Contents')->contentEx_99 = [__CLASS__, 'contentEx'];
        Plugin::factory('\Widget\Base\Contents')->excerptEx_99 = [__CLASS__, 'excerptEx'];

        Plugin::factory('\Widget\Feedback')->finishComment = [__CLASS__, 'rememberCommentPermission'];

        $url = Common::url('options-plugin.php?config=AAEditor', Helper::options()->adminUrl);
        return _t(/** @lang text */ '插件已启用，<a href="%s">点此进入插件设置</a>', $url);
    }

    /**
     * 禁用插件
     *
     * @return string
     * @throws Exception|Db\Exception
     */
    public static function deactivate(): string
    {
        $db = Db::get();
        // 清理旧版本遗留的失效 Action 路由
        $actionTable = Helper::options()->actionTable;
        if (is_array($actionTable) && ($actionTable['editor'] ?? null) === __NAMESPACE__ . '\Action') {
            Helper::removeAction('editor');
        }
        if (Util::pluginOption('XCleanDatabase', 'none') === 'clean') {
            $db->query($db->delete('table.options')->where('name = ?', "plugin:AAEditorBackup"));
            return _t("数据清理成功，插件已禁用！");
        } else {
            return _t("插件已禁用，但备份数据未清理。");
        }
    }

    /**
     * 前台附加 CSS JS
     * @return void
     * @throws Exception
     */
    public static function archiveFooter($archive)
    {
        self::collectManifest();
        ?>
        <script src="<?php echo Util::pluginStatic('js', 'masonry.pkgd.min.js'); ?>"></script>
        <script src="<?php echo Util::pluginStatic('js', 'front.js'); ?>"></script>
        <?php
        if (Util::pluginOption('XMermaidSupport', 'on') === 'on') {
            ?>
            <link rel="stylesheet" href="<?php echo Util::pluginStatic('css', 'mermaid.css'); ?>">
            <script src="<?php echo Util::pluginStatic('js', 'mermaid.min.js'); ?>"></script>
            <script src="<?php echo Util::pluginStatic('js', 'mermaid.js'); ?>"></script>
            <?php
        }
        if (Util::pluginOption('XEditorContentStyle', 'on') === 'on') {
            ?>
            <link rel="stylesheet"
                  href="<?php echo Util::pluginStatic('css', 'front-content.css'); ?>">
            <?php
        }
        if (Util::pluginOption('XFrontFenceStyle', 'on') === 'on') {
            ?>
            <link rel="stylesheet"
                  href="<?php echo Util::pluginStatic('css', 'front-fence.css'); ?>">
            <?php
        }
        if (Util::pluginOption('XFrontFenceTabsStyle', 'on') === 'on') {
            ?>
            <link rel="stylesheet"
                  href="<?php echo Util::pluginStatic('css', 'front-tabs.css'); ?>">
            <?php
        }
        $lfa = Util::pluginOption('XLoadFontAwesome', 'auto');
        if ($lfa === 'on') {
            // 引入字体图标
            ?>
            <link rel="stylesheet"
                  href="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css'); ?>">
            <?php
        } else if ($lfa === 'auto') {
            ?>
            <script>
                (function () {
                    function loadFontAwesome() {
                        if (document.querySelector('.fa')) {
                            let rel = document.createElement('link');
                            rel.rel = 'stylesheet';
                            rel.href = '<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css'); ?>';
                            document.body.appendChild(rel);
                        }
                    }

                    loadFontAwesome();
                    document.addEventListener('pjax:complete', () => {
                        loadFontAwesome();
                    });
                })();
            </script>
            <?php
        }
        if (Util::pluginOption('XMathJaxSupport', 'on') === 'on') {
            $refreshScript = <<<'JS'
document.addEventListener('pjax:complete', async () => {
    try {
        await window.AAEditorMathSource?.typeset(document.body);
    } catch (e) {
    }
});
JS;
            self::renderMathJaxSupport($refreshScript);
        }
        ?>
        <?php
        $cssFiles = Util::listHljsCss();
        $filename = Util::normalizeHljsCss((string)Util::pluginOption('XHljs', 'off'));
        if ($filename !== "off" && array_key_exists($filename, $cssFiles)) {
            ?>
            <script
                    src="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/gh/highlightjs/cdn-release@11/build/highlight.min.js') ?>"></script>
            <link rel="stylesheet"
                  href="<?php echo Common::url(preg_replace("/(?<!\.min)\.css$/", ".min.css", $filename), Util::parseJSD('https://cdn.jsdelivr.net/gh/highlightjs/cdn-release@11/build/styles/')) ?>">
            <link rel="stylesheet" href="<?php echo Util::pluginStatic('css', 'hljs.css') ?>"/>
            <script>
                window.AAEditorCodeBlocksConfig = Object.assign({}, window.AAEditorCodeBlocksConfig || {}, {
                    messages: {
                        copyButtonTitle: '<?php _e("点击复制"); ?>',
                        copySuccessTitle: '<?php _e("复制成功"); ?>',
                        copyErrorTitle: '<?php _e("复制失败，请手动复制"); ?>'
                    }
                });
            </script>
            <?php
        }
    }

    /**
     * 编辑页面附加 CSS JS
     * @return void
     * @throws Exception
     */
    public static function editorFooter()
    {
        if (Util::pluginOption('XEditorEnabled', 'on') !== 'on'
            || Util::pluginOption('XInsertALlImages', 'on') !== 'on') {
            return;
        }
        $admin_dir = Common::url(trim(defined('__TYPECHO_ADMIN_DIR__') ? __TYPECHO_ADMIN_DIR__ : '/admin/', '/'), __TYPECHO_ROOT_DIR__);
        $css_path = Common::url('css/style.css', $admin_dir);
        if (is_file($css_path)): ?>
            <script>
                (function () {
                    if ($('#ph-insert-images').length == 0)
                        $('#upload-panel').append(`<span id="ph-insert-images" class="ph-btn"><?php _e("插入所有图片") ?></span>`);

                    $('#ph-insert-images').off('click').on('click', function () {
                        let fileList = $('#file-list').children('li'),
                            text = "";
                        fileList.each((num, el) => {
                            let item = $(el);
                            if (item.data('image')) {
                                text += "\n" + "![{name}]({url})".replace('{name}', item.find('.insert').text()).replace('{url}', item.data('url'));
                            }
                        });
                        $('body').trigger('XEditorReplaceSelection', [text]);
                    });
                })();

            </script>
        <?php
        endif;
    }

    /**
     * 自定义编辑器
     * @param $content
     * @return void
     * @throws Exception
     */
    public static function richEditor($content)
    {
        $options = Helper::options();
        Util::collectManifest();
        if (Util::pluginOption('XEditorEnabled', 'on') === 'on') {
            ?>
            <link rel="stylesheet" href="<?php echo Util::pluginStatic('css', 'main.css'); ?>"/>
            <link rel="stylesheet" href="<?php echo Util::pluginStatic('css', 'mermaid.css'); ?>"/>
            <script src="<?php echo Util::pluginStatic('js', 'hyperdown.js') ?>"></script>
            <script src="<?php $options->adminStaticUrl('js', 'pagedown.js'); ?>"></script>
            <?php if (!\TypechoPlugin\AAEditor\Plugin::isTypechoGe13()): ?>
                <script src="<?php $options->adminStaticUrl('js', 'paste.js'); ?>"></script>
            <?php endif; ?>
            <script src="<?php $options->adminStaticUrl('js', 'purify.js'); ?>"></script>
            <script src="<?php echo Util::pluginStatic('js', 'previewUtils.js'); ?>"></script>
            <script src="<?php echo Util::pluginStatic('js', 'mermaid.min.js'); ?>"></script>
            <script src="<?php echo Util::pluginStatic('js', 'mermaid.js'); ?>"></script>
            <script
                    src="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/html-to-md@0.8.5/dist/index.min.js'); ?>"></script>
            <link rel="stylesheet" type="text/css"
                  href="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.css'); ?>">
            <script type="text/javascript"
                    src="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/toastify-js@1.12.0/src/toastify.min.js'); ?>"></script>
            <script type="text/javascript"
                    src="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/clipboard@2/dist/clipboard.min.js'); ?>"></script>
            <script>
                $(document).ready(function () {
                    var options = {}, isMarkdown = <?php echo intval(!$content->have() || $content->isMarkdown); ?>;

                    options.strings = {
                        bold: '<?php _e('加粗'); ?> <strong> Ctrl+B',
                        boldexample: '<?php _e('加粗文字'); ?>',

                        italic: '<?php _e('斜体'); ?> <em> Ctrl+I',
                        italicexample: '<?php _e('斜体文字'); ?>',

                        link: '<?php _e('链接'); ?> <a> Ctrl+L',
                        linkdescription: '<?php _e('请输入链接描述'); ?>',

                        quote: '<?php _e('引用'); ?> <blockquote> Ctrl+Q',
                        quoteexample: '<?php _e('引用文字'); ?>',

                        code: '<?php _e('代码'); ?> <pre><code> Ctrl+K',
                        codeexample: '<?php _e('请输入代码'); ?>',

                        image: '<?php _e('图片'); ?> <img> Ctrl+G',
                        imagedescription: '<?php _e('请输入图片描述'); ?>',

                        olist: '<?php _e('数字列表'); ?> <ol> Ctrl+O',
                        ulist: '<?php _e('普通列表'); ?> <ul> Ctrl+U',
                        litem: '<?php _e('列表项目'); ?>',

                        heading: '<?php _e('标题'); ?> <h1>/<h2> Ctrl+H',
                        headingexample: '<?php _e('标题文字'); ?>',

                        hr: '<?php _e('分割线'); ?> <hr> Ctrl+R',
                        more: '<?php _e('摘要分割线'); ?> <!--more--> Ctrl+M',

                        undo: '<?php _e('撤销'); ?> - Ctrl+Z',
                        redo: '<?php _e('重做'); ?> - Ctrl+Y',
                        redomac: '<?php _e('重做'); ?> - Ctrl+Shift+Z',

                        fullscreen: '<?php _e('全屏'); ?> - Ctrl+J',
                        exitFullscreen: '<?php _e('退出全屏'); ?> - Ctrl+E',
                        fullscreenUnsupport: '<?php _e('此浏览器不支持全屏操作'); ?>',

                        imagedialog: '<p><b><?php _e('插入图片'); ?></b></p><p><?php _e('请在下方的输入框内输入要插入的远程图片地址'); ?></p><p><?php _e('您也可以使用附件功能插入上传的本地图片'); ?></p>',
                        linkdialog: '<p><b><?php _e('插入链接'); ?></b></p><p><?php _e('请在下方的输入框内输入要插入的链接地址'); ?></p>',

                        ok: '<?php _e('确定'); ?>',
                        cancel: '<?php _e('取消'); ?>',

                        help: '<?php _e('Markdown语法帮助'); ?>'
                    };

                    var isFullScreen = false,
                        textarea = $('#text'),
                        toolbar = $('<div class="editor" id="wmd-button-bar-aaeditor" />').insertBefore(textarea.parent()),
                        pWrapper = $('<div id="wmd-preview-wrapper-aaeditor" />').insertAfter("#text"),
                        preview = $('<div id="wmd-preview-aaeditor" />').appendTo(pWrapper),
                        editor,
                        reloadScroll,
                        syncFrameId = 0,
                        previewRefreshCount = 0,
                        debugPrefix = '[AAEditor:scroll-sync]';

                    function debugLog() {
                        var args = Array.prototype.slice.call(arguments);
                        args.unshift(debugPrefix);
                        console.log.apply(console, args);
                    }

                    function createThrottle(interval, handler) {
                        var lastTime = 0;
                        return function () {
                            var now = Date.now();
                            if (now - lastTime < interval) {
                                return;
                            }
                            lastTime = now;
                            return handler.apply(this, arguments);
                        };
                    }

                    function getTextareaLineHeight() {
                        var textareaElement = textarea.get(0);
                        if (!textareaElement) {
                            return 24;
                        }

                        var lineHeight = parseFloat(window.getComputedStyle(textareaElement).lineHeight);
                        if (isNaN(lineHeight) || lineHeight <= 0) {
                            lineHeight = 24;
                        }
                        return lineHeight;
                    }

                    function getOffsetTopWithinContainer(element, container) {
                        var offsetTop = 0,
                            current = element;

                        while (current && current !== container) {
                            offsetTop += current.offsetTop || 0;
                            current = current.offsetParent;
                        }

                        return offsetTop;
                    }

                    function findLineAnchor(lineNumber) {
                        var anchors = preview.find('.line[data-start][data-end]').toArray(),
                            nearest = null;

                        for (var i = 0; i < anchors.length; i++) {
                            var anchor = anchors[i],
                                start = parseInt(anchor.getAttribute('data-start') || '0', 10),
                                end = parseInt(anchor.getAttribute('data-end') || String(start), 10);

                            if (isNaN(start) || isNaN(end)) {
                                continue;
                            }

                            nearest = {
                                element: anchor,
                                start: start,
                                end: end
                            };

                            if (lineNumber >= start && lineNumber <= end) {
                                return nearest;
                            }

                            if (start > lineNumber) {
                                return nearest;
                            }
                        }

                        return nearest;
                    }

                    function collectLineAnchors() {
                        var previewElement = preview.get(0);
                        if (!previewElement) {
                            return [];
                        }

                        return preview.find('.line[data-start][data-end]').toArray()
                            .map(function (anchor) {
                                var start = parseInt(anchor.getAttribute('data-start') || '0', 10),
                                    end = parseInt(anchor.getAttribute('data-end') || String(start), 10);

                                if (isNaN(start) || isNaN(end)) {
                                    return null;
                                }

                                return {
                                    element: anchor,
                                    start: start,
                                    end: end,
                                    top: getOffsetTopWithinContainer(anchor, previewElement),
                                    height: anchor.offsetHeight || 0
                                };
                            })
                            .filter(Boolean);
                    }

                    function syncPreviewByRatio(reason, shouldLog) {
                        var textareaElement = textarea.get(0),
                            previewWrapperElement = pWrapper.get(0);

                        if (!textareaElement || !previewWrapperElement) {
                            if (shouldLog) {
                                debugLog('fallback-sync:skip', {
                                    reason: reason,
                                    textareaElement: !!textareaElement,
                                    previewWrapperElement: !!previewWrapperElement
                                });
                            }
                            return;
                        }

                        var textareaScrollableHeight = textareaElement.scrollHeight - textareaElement.clientHeight,
                            previewScrollableHeight = previewWrapperElement.scrollHeight - previewWrapperElement.clientHeight;

                        if (previewScrollableHeight <= 0) {
                            if (shouldLog) {
                                debugLog('fallback-sync:skip-no-preview-scroll', {
                                    reason: reason,
                                    previewScrollableHeight: previewScrollableHeight
                                });
                            }
                            return;
                        }

                        if (textareaElement.scrollTop <= 1) {
                            previewWrapperElement.scrollTop = 0;
                            if (shouldLog) {
                                debugLog('fallback-sync:clamp-top', {
                                    reason: reason
                                });
                            }
                            return;
                        }

                        if (textareaScrollableHeight > 0 && textareaElement.scrollTop >= textareaScrollableHeight - 1) {
                            previewWrapperElement.scrollTop = previewScrollableHeight;
                            if (shouldLog) {
                                debugLog('fallback-sync:clamp-bottom', {
                                    reason: reason,
                                    previewScrollableHeight: previewScrollableHeight
                                });
                            }
                            return;
                        }

                        var ratio = textareaScrollableHeight <= 0 ? 0 : textareaElement.scrollTop / textareaScrollableHeight,
                            targetScrollTop = Math.max(0, Math.min(previewScrollableHeight * ratio, previewScrollableHeight));

                        previewWrapperElement.scrollTop = targetScrollTop;
                        if (shouldLog) {
                            debugLog('fallback-sync:apply', {
                                reason: reason,
                                ratio: ratio,
                                textareaScrollTop: textareaElement.scrollTop,
                                textareaScrollableHeight: textareaScrollableHeight,
                                previewScrollableHeight: previewScrollableHeight,
                                targetScrollTop: targetScrollTop
                            });
                        }
                    }

                    function syncPreviewToEditor(reason, shouldLog) {
                        var textareaElement = textarea.get(0),
                            previewWrapperElement = pWrapper.get(0),
                            previewElement = preview.get(0);

                        if (!textareaElement || !previewWrapperElement || !previewElement) {
                            syncPreviewByRatio(reason, shouldLog);
                            return;
                        }

                        var previewScrollableHeight = previewWrapperElement.scrollHeight - previewWrapperElement.clientHeight;
                        if (previewScrollableHeight <= 0) {
                            if (shouldLog) {
                                debugLog('anchor-sync:skip-no-preview-scroll', {
                                    reason: reason
                                });
                            }
                            return;
                        }

                        var textareaScrollableHeight = textareaElement.scrollHeight - textareaElement.clientHeight;
                        if (textareaElement.scrollTop <= 1) {
                            previewWrapperElement.scrollTop = 0;
                            if (shouldLog) {
                                debugLog('anchor-sync:clamp-top', {
                                    reason: reason
                                });
                            }
                            return;
                        }

                        if (textareaScrollableHeight > 0 && textareaElement.scrollTop >= textareaScrollableHeight - 1) {
                            previewWrapperElement.scrollTop = previewScrollableHeight;
                            if (shouldLog) {
                                debugLog('anchor-sync:clamp-bottom', {
                                    reason: reason,
                                    previewScrollableHeight: previewScrollableHeight
                                });
                            }
                            return;
                        }

                        var lineHeight = getTextareaLineHeight(),
                            lineNumber = Math.max(0, Math.floor(textareaElement.scrollTop / lineHeight)),
                            lineOffset = textareaElement.scrollTop - lineNumber * lineHeight,
                            lineProgress = lineHeight > 0 ? lineOffset / lineHeight : 0,
                            anchors = collectLineAnchors(),
                            ratioTargetScrollTop = textareaScrollableHeight <= 0
                                ? 0
                                : previewScrollableHeight * (textareaElement.scrollTop / textareaScrollableHeight);

                        if (!anchors.length) {
                            syncPreviewByRatio(reason + ':no-anchor', shouldLog);
                            return;
                        }

                        var targetScrollTop = null,
                            debugPayload = {
                                reason: reason,
                                lineNumber: lineNumber,
                                anchorCount: anchors.length
                            };

                        for (var i = 0; i < anchors.length; i++) {
                            var anchor = anchors[i],
                                nextAnchor = anchors[i + 1] || null,
                                anchorHeight = anchor.height || lineHeight,
                                anchorSpan = Math.max(anchor.end - anchor.start, 0);

                            if (lineNumber >= anchor.start && lineNumber <= anchor.end) {
                                var anchorRatio = anchorSpan > 0
                                    ? (lineNumber - anchor.start + lineProgress) / (anchorSpan + 1)
                                    : lineProgress;
                                targetScrollTop = anchor.top + anchorHeight * anchorRatio;
                                debugPayload.mode = 'anchor-range';
                                debugPayload.anchorStart = anchor.start;
                                debugPayload.anchorEnd = anchor.end;
                                debugPayload.anchorTop = anchor.top;
                                debugPayload.anchorHeight = anchorHeight;
                                break;
                            }

                            if (nextAnchor && lineNumber > anchor.end && lineNumber < nextAnchor.start) {
                                var gapSpan = Math.max(nextAnchor.start - anchor.end, 1),
                                    gapRatio = (lineNumber - anchor.end + lineProgress) / gapSpan,
                                    fromTop = anchor.top + anchorHeight,
                                    toTop = nextAnchor.top;
                                targetScrollTop = fromTop + (toTop - fromTop) * gapRatio;
                                debugPayload.mode = 'anchor-gap';
                                debugPayload.anchorStart = anchor.start;
                                debugPayload.anchorEnd = anchor.end;
                                debugPayload.nextAnchorStart = nextAnchor.start;
                                debugPayload.nextAnchorEnd = nextAnchor.end;
                                debugPayload.fromTop = fromTop;
                                debugPayload.toTop = toTop;
                                break;
                            }
                        }

                        if (targetScrollTop === null) {
                            var lastAnchor = anchors[anchors.length - 1];
                            if (lineNumber >= lastAnchor.end) {
                                var lastAnchorHeight = lastAnchor.height || lineHeight,
                                    trailingRatio = Math.min(
                                        1,
                                        Math.max(
                                            0,
                                            (lineNumber - lastAnchor.end + lineProgress) /
                                            Math.max(1, (textareaScrollableHeight - textareaElement.scrollTop) / lineHeight)
                                        )
                                    );
                                targetScrollTop = lastAnchor.top + lastAnchorHeight + (previewScrollableHeight - (lastAnchor.top + lastAnchorHeight)) * trailingRatio;
                                debugPayload.mode = 'anchor-tail';
                                debugPayload.anchorStart = lastAnchor.start;
                                debugPayload.anchorEnd = lastAnchor.end;
                            } else {
                                syncPreviewByRatio(reason + ':interpolate-fallback', shouldLog);
                                return;
                            }
                        }

                        var topBlendRange = Math.max(80, Math.min(textareaElement.clientHeight * 0.8, 240)),
                            bottomBlendRange = Math.max(80, Math.min(textareaElement.clientHeight * 0.8, 240)),
                            distanceToTop = textareaElement.scrollTop,
                            distanceToBottom = Math.max(0, textareaScrollableHeight - textareaElement.scrollTop);

                        if (distanceToTop < topBlendRange) {
                            var topBlendWeight = distanceToTop / topBlendRange;
                            targetScrollTop = ratioTargetScrollTop * (1 - topBlendWeight) + targetScrollTop * topBlendWeight;
                            debugPayload.edgeBlend = 'top';
                            debugPayload.edgeBlendWeight = topBlendWeight;
                        } else if (distanceToBottom < bottomBlendRange) {
                            var bottomBlendWeight = distanceToBottom / bottomBlendRange;
                            targetScrollTop = previewScrollableHeight * (1 - bottomBlendWeight) + targetScrollTop * bottomBlendWeight;
                            debugPayload.edgeBlend = 'bottom';
                            debugPayload.edgeBlendWeight = bottomBlendWeight;
                        }

                        targetScrollTop = Math.max(
                            0,
                            Math.min(targetScrollTop, previewScrollableHeight)
                        );

                        previewWrapperElement.scrollTop = targetScrollTop;
                        if (shouldLog) {
                            debugPayload.targetScrollTop = targetScrollTop;
                            debugLog('anchor-sync:apply', debugPayload);
                        }
                    }

                    function schedulePreviewSync(reason, shouldLog) {
                        if (syncFrameId) {
                            cancelAnimationFrame(syncFrameId);
                        }
                        syncFrameId = requestAnimationFrame(function () {
                            syncFrameId = 0;
                            syncPreviewToEditor(reason, shouldLog);
                        });
                    }

                    function initMarkdownEditor() {
                        debugLog('initMarkdownEditor:start', {
                            isMarkdown: isMarkdown,
                            textareaFound: textarea.length > 0,
                            previewFound: preview.length > 0,
                            wrapperFound: pWrapper.length > 0,
                            hasScrollableEditor: typeof scrollableEditor,
                            hasXEditor: typeof window.XEditor
                        });
                        var converter = new HyperDown();
                        editor = new Markdown.Editor(converter, '-aaeditor', options);
                        debugLog('Markdown.Editor:created', {
                            editorCreated: !!editor
                        });

                        // 自动跟随
                        converter.enableHtml(true);
                        converter.enableLine(true);
                        debugLog('converter:line-enabled');
                        reloadScroll = null;
                        debugLog('preview-sync:delegated', {
                            strategy: 'main.js'
                        });

                        textarea.on('scroll', createThrottle(200, function () {
                            debugLog('event:textarea-scroll', {
                                scrollTop: textarea.scrollTop(),
                                scrollHeight: textarea.get(0) ? textarea.get(0).scrollHeight : null,
                                clientHeight: textarea.get(0) ? textarea.get(0).clientHeight : null
                            });
                        }));

                        pWrapper.on('scroll', createThrottle(200, function () {
                            debugLog('event:preview-wrapper-scroll', {
                                scrollTop: pWrapper.scrollTop(),
                                scrollHeight: pWrapper.get(0) ? pWrapper.get(0).scrollHeight : null,
                                clientHeight: pWrapper.get(0) ? pWrapper.get(0).clientHeight : null
                            });
                        }));

                        preview.on('scroll', createThrottle(200, function () {
                            debugLog('event:preview-scroll', {
                                scrollTop: preview.scrollTop(),
                                scrollHeight: preview.get(0) ? preview.get(0).scrollHeight : null,
                                clientHeight: preview.get(0) ? preview.get(0).clientHeight : null
                            });
                        }));

                        let additionalTags = ["x-tabs"];

                        converter.blockHtmlTags = additionalTags.length ?
                            converter.blockHtmlTags.concat("|" + additionalTags.join("|")) :
                            converter.blockHtmlTags;

                        // 修正白名单
                        converter.hook('makeHtml', function (html) {
                            // 不处理 pre/code
                            const blocks = new Map();
                            let prefix;
                            do {
                                const random = crypto.getRandomValues(new Uint32Array(4));
                                prefix = '__AAEDITOR_CODE_' + Array.from(random, (value) => value.toString(16)).join('_') + '_';
                            } while (html.includes(prefix));
                            html = html.replace(/(?:<pre\b[^>]*>.*?<\/pre>|<code\b[^>]*>.*?<\/code>)/gims, function (match) {
                                const holder = '<pre>' + prefix + blocks.size + '__</pre>';
                                blocks.set(holder, match);
                                return holder;
                            });

                            html = html.replace('<p><!--more--></p>', '<!--more-->');

                            if (html.indexOf('<!--more-->') > 0) {
                                var parts = html.split(/\s*<\!\-\-more\-\->\s*/),
                                    summary = parts.shift(),
                                    details = parts.join('');

                                html = '<div class="summary">' + summary + '</div>'
                                    + '<div class="details">' + details + '</div>';
                            }

                            // 替换block
                            html = html.replace(/<(iframe|embed)\s+([^>]*)>/ig, function (all, tag, src) {
                                if (src[src.length - 1] == '/') {
                                    src = src.substring(0, src.length - 1);
                                }

                                return '<div class="embed"><strong>'
                                    + tag + '</strong> : ' + $.trim(src) + '</div>';
                            });

                            // 处理短代码
                            if ("XPreviewUtils" in window && typeof window.XPreviewUtils.processHtml === "function") {
                                let processedHtml = window.XPreviewUtils.processHtml(html);
                                if (processedHtml && typeof html === "string") html = processedHtml;
                            }

                            // 还原 pre/code
                            html = html.replace(/<pre>__AAEDITOR_CODE_[a-f0-9_]+__<\/pre>/g, function (holder) {
                                return blocks.has(holder) ? blocks.get(holder) : holder;
                            });

                            // 不注释塞不了 HTML
                            // return DOMPurify.sanitize(html, {USE_PROFILES: {html: true}});
                            return html;
                        });

                        editor.hooks.chain('onPreviewRefresh', function () {
                            var images = $('img', preview), count = images.length;
                            previewRefreshCount++;
                            debugLog('hook:onPreviewRefresh', {
                                previewRefreshCount: previewRefreshCount,
                                imageCount: count,
                                lineCount: preview.find('.line[data-start][data-end]').length,
                                previewHtmlLength: preview.html() ? preview.html().length : 0
                            });

                            if (count > 0) {
                                images.bind('load error', function () {
                                    count--;
                                    debugLog('image:load-or-error', {
                                        remaining: count,
                                        src: this.currentSrc || this.src || null
                                    });

                                    if (count == 0) {
                                        $('body').trigger('XEditorPreviewEnd');
                                    }
                                });
                            }

                            // 修复 p 包裹问题
                            if (preview.children().length === 1 && preview.children().first().is('p')) {
                                preview.html(preview.children().first().html());
                            }

                            $('body').trigger('XEditorPreviewEnd');
                        });

                        $('body').on('XEditorPreviewEnd', function () {
                            debugLog('event:XEditorPreviewEnd', {
                                previewRefreshCount: previewRefreshCount,
                                lineCount: preview.find('.line[data-start][data-end]').length,
                                previewWrapperScrollTop: pWrapper.scrollTop(),
                                previewWrapperScrollHeight: pWrapper.get(0) ? pWrapper.get(0).scrollHeight : null,
                                previewScrollTop: preview.scrollTop(),
                                previewScrollHeight: preview.get(0) ? preview.get(0).scrollHeight : null
                            });
                        });
                        <?php \Typecho\Plugin::factory('admin/editor-js.php')->markdownEditor($content); ?>

                        var th = textarea.height(), ph = preview.height(),
                            uploadBtn = $('<button type="button" id="btn-fullscreen-upload" class="btn btn-link">'
                                + '<i class="i-upload"><?php _e('附件'); ?></i></button>')
                                .prependTo('.submit .right')
                                .click(function () {
                                    $('a', $('.typecho-option-tabs li').not('.active')).trigger('click');
                                    return false;
                                });

                        $('.typecho-option-tabs li').click(function () {
                            uploadBtn.find('i').toggleClass('i-upload-active',
                                $('#tab-files-btn', this).length > 0);
                        });

                        editor.hooks.chain('enterFakeFullScreen', function () {
                            th = textarea.height();
                            ph = preview.height();
                            let tbh = toolbar.outerHeight();
                            $(document.body).addClass('fullscreen');
                            var h = $(window).height() - tbh;
                            textarea.css('height', h).get(0).style.setProperty('--offset-top', tbh + 'px');
                            document.querySelector('p.submit').style.setProperty('--offset-height', tbh + 'px');
                            preview.parent().css('height', h).get(0).style.setProperty('--offset-top', tbh + 'px');
                            isFullScreen = true;
                        });

                        editor.hooks.chain('enterFullScreen', function () {
                            $(document.body).addClass('fullscreen');
                            var h = window.screen.height - toolbar.outerHeight();
                            textarea.css('height', h);
                            preview.parent().css('height', h);
                            isFullScreen = true;
                        });

                        editor.hooks.chain('exitFullScreen', function () {
                            $(document.body).removeClass('fullscreen');
                            textarea.height(th);
                            preview.parent().height(textarea.outerHeight());
                            isFullScreen = false;
                        });

                        editor.hooks.chain('commandExecuted', function () {
                            textarea.trigger('input');
                        });

                        editor.run();

                        textarea.get(0).pagedown = editor;

                        textarea.parent().addClass('edit-area');

                        // 移动按钮（如有需要）
                        let originalBar = $('#wmd-button-row');
                        let targetBar = $('#wmd-button-row-aaeditor');

                        // 初始移动所有子节点
                        originalBar.children().toArray().reverse().forEach((el) => {
                            targetBar.append(el);
                        });

                        // 创建观察器实例
                        let observer = new MutationObserver(function (mutations) {
                            mutations.forEach(function (mutation) {
                                // 检查是否有新增的节点
                                if (mutation.addedNodes.length > 0) {
                                    // 将新增的节点按相反顺序移动到targetBar
                                    $(mutation.addedNodes).toArray().reverse().forEach((el) => {
                                        targetBar.append(el);
                                    });
                                }
                            });
                        });

                        // 配置观察选项
                        const config = {
                            childList: true  // 观察子节点的添加或删除
                        };

                        // 开始观察目标节点
                        observer.observe(originalBar[0], config);


                        // 初始化预览区域大小
                        let previewArea = $('#wmd-preview-wrapper-aaeditor');
                        previewArea.css('height', (parseInt($('#text').outerHeight())) + 'px');

                        // 拖拽实时改变大小
                        let resizeBtn = $('.edit-area .resize'),
                            btnPress = false;
                        resizeBtn.on('mousedown', () => {
                            document.addEventListener('mousemove', mouseMove);
                            document.addEventListener('mouseup', mouseUp);
                            btnPress = true;
                            previewArea.css("opacity", 0.25);

                            function mouseMove() {
                                if (btnPress) {
                                    previewArea.css('height', (parseInt(textarea.outerHeight()) + 'px'));
                                }
                            }

                            function mouseUp() {
                                btnPress = false;
                                previewArea.css("opacity", 1);
                                previewArea.css('height', (parseInt(textarea.outerHeight()) + 'px'));
                                document.removeEventListener('mousemove', mouseMove);
                                document.removeEventListener('mouseup', mouseUp);
                            }
                        });

                        // 优化图片及文件附件插入 Thanks to Markxuxiao
                        Typecho.insertFileToEditor = function (file, url, isImage) {
                            let html = isImage ? '![' + file + '](' + url + ')'
                                : '[' + file + '](' + url + ')';
                            if (XEditor.insertProcessors && Array.isArray(XEditor.insertProcessors)) {
                                for (let i = 0; i < XEditor.insertProcessors.length; i++) {
                                    if (typeof XEditor.insertProcessors[i] === 'function') {
                                        let {
                                            html: _html,
                                            done
                                        } = XEditor.insertProcessors[i].call(XEditor, file, url, isImage, html);
                                        if (typeof _html === "string") {
                                            html = _html;
                                        }
                                        if (done) {
                                            break;
                                        }
                                    }
                                }
                            }
                            $('body').trigger('XEditorReplaceSelection', [html]);
                        };

                        <?php if (\TypechoPlugin\AAEditor\Plugin::isTypechoGe13()): ?>
                        textarea.bind('paste', function (e) {
                            const items = (e.clipboardData || e.originalEvent.clipboardData).items;

                            for (const item of items) {
                                if (item.kind === 'file') {
                                    const file = item.getAsFile();

                                    if (file.size > 0) {
                                        if (!file.name) {
                                            file.name = (new Date()).toISOString().replace(/\..+$/, '')
                                                + '.' + file.type.split('/').pop();
                                        }

                                        Typecho.uploadFile(file);
                                    }
                                }
                            }
                        });
                        <?php else: ?>
                        // 剪贴板复制图片
                        textarea.pastableTextarea().on('pasteImage', function (e, data) {
                            var name = data.name ? data.name.replace(/[\(\)\[\]\*#!]/g, '') : (new Date()).toISOString().replace(/\..+$/, '');
                            if (!name.match(/\.[a-z0-9]{2,}$/i)) {
                                var ext = data.blob.type.split('/').pop();
                                name += '.' + ext;
                            }

                            Typecho.uploadFile(new File([data.blob], name), name);
                        });
                        <?php endif; ?>

                        // 上传完成后自动插入
                        const splitRegex = /[\s,|]/gm;
                        const types = '<?php echo Util::pluginOption('XDisableAttachAutoInsert', ''); ?>'.replace(splitRegex, '|').split('|');
                        Typecho.uploadComplete = function (file) {
                            if (file.type.length && types.includes(file.type)) return;
                            Typecho.insertFileToEditor(file.title, file.url, file.isImage);
                        };
                    }

                    // 非 Markdown 提示
                    if (isMarkdown) {
                        $('<input type="hidden" name="markdown" value="1" />').appendTo('.submit');
                        textarea.attr('markdown', 1);
                        initMarkdownEditor();
                    } else {
                        let notice = $('<div class="message notice"><?php _e('这篇文章不是由Markdown语法创建的，为你转换为 Markdown 并继续编辑？'); ?> '
                            + '<button class="btn btn-xs primary yes"><?php _e('是'); ?></button> '
                            + '<button class="btn btn-xs no"><?php _e('否'); ?></button></div>')
                            .hide().insertBefore($("#text")).slideDown();

                        $('.yes', notice).click(function () {
                            notice.remove();
                            textarea.attr('markdown', 1)
                            $('<input type="hidden" name="markdown" value="1" />').appendTo('.submit');
                            let text = textarea.val(),
                                newText = html2md(text);
                            initMarkdownEditor();
                            editor.textOperation(function () {
                                textarea.val(newText);
                            });
                            $('body').trigger('XEditorInit', []);
                        });

                        $('.no', notice).click(function () {
                            textarea.attr('markdown', 0)
                            notice.remove();
                        });
                    }

                    // 增加发布工具栏显示方向切换
                    let toggleDirection = $(`<button id="toggle-vertical" class="btn square secondary" type="button" title="<?php _e("切换显示方向") ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" width="20" height="20"><path d="M17.699219 14.099609C15.999219 14.099609 14.699219 15.399609 14.699219 17.099609L14.699219 94C14.699219 105 23.599609 113.90039 34.599609 113.90039C45.599609 113.90039 54.5 105 54.5 94L54.5 17.099609C54.5 15.499609 53.2 14.099609 51.5 14.099609L17.699219 14.099609 z M 20.699219 20.099609L48.5 20.099609L48.5 33.699219L20.699219 33.699219L20.699219 20.099609 z M 76.199219 24.599609C75.399219 24.599609 74.599609 24.9 74.099609 25.5L58.300781 41.5C57.100781 42.7 57.200781 44.599219 58.300781 45.699219C59.500781 46.899219 61.4 46.799219 62.5 45.699219L76.199219 31.800781L96 51.599609L58.400391 89.900391C57.200391 91.100391 57.300391 92.999609 58.400391 94.099609C59.000391 94.699609 59.7 95 60.5 95C61.3 95 62.099609 94.699609 62.599609 94.099609L88.099609 80L107.40039 80L107.40039 108L54.300781 108.09961C52.700781 108.09961 51.400391 109.49961 51.400391 111.09961C51.400391 112.79961 52.700391 114.09961 54.400391 114.09961L110.5 114C112.2 114 113.5 112.7 113.5 111L113.40039 76.900391C113.40039 76.100391 113.1 75.300781 112.5 74.800781C111.9 74.200781 111.20039 73.900391 110.40039 73.900391L82.400391 74L102.30078 53.699219C103.40078 52.499219 103.40078 50.6 102.30078 49.5L78.300781 25.5C77.700781 24.9 76.999219 24.599609 76.199219 24.599609 z M 20.699219 39.699219L48.5 39.699219L48.5 54.199219L20.699219 54.199219L20.699219 39.699219 z M 20.699219 60.199219L48.5 60.199219L48.5 73.800781L20.699219 73.800781L20.699219 60.199219 z M 20.699219 79.800781L48.5 79.800781L48.5 94C48.5 101.7 42.299609 107.90039 34.599609 107.90039C26.899609 107.90039 20.699219 101.7 20.699219 94L20.699219 79.800781 z M 34.599609 91 A 3 3 0 0 0 31.599609 94 A 3 3 0 0 0 34.599609 97 A 3 3 0 0 0 37.599609 94 A 3 3 0 0 0 34.599609 91 z"/></svg></button`)
                        .on('click', function () {
                            let newVerticalStatus = (localStorage.getItem('submit-vertical') || "false") === 'true' ? 'false' : 'true';
                            localStorage.setItem('submit-vertical', newVerticalStatus);
                            $("p.submit").attr('vertical', newVerticalStatus);
                        });
                    $("p.submit").attr('vertical', localStorage.getItem('submit-vertical') || "false")
                        .prepend(toggleDirection);
                    setOffsetLeft();
                    window.addEventListener('resize', setOffsetLeft);

                    function setOffsetLeft() {
                        document.querySelector("p.submit").style.setProperty('--offset-left', (document.querySelector('.container').offsetLeft - 35) + 'px');
                    }

                    let toggleWideScreen = $(`<button id="toggle-widescreen" class="btn square secondary" type="button" title="<?php _e("切换宽屏显示") ?>"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="20" height="20"><path d="M4 8L4 24L6 24L6 8 Z M 8 8C7.449219 8 7 8.449219 7 9C7 9.550781 7.449219 10 8 10C8.550781 10 9 9.550781 9 9C9 8.449219 8.550781 8 8 8 Z M 12 8C11.449219 8 11 8.449219 11 9C11 9.550781 11.449219 10 12 10C12.550781 10 13 9.550781 13 9C13 8.449219 12.550781 8 12 8 Z M 16 8C15.449219 8 15 8.449219 15 9C15 9.550781 15.449219 10 16 10C16.550781 10 17 9.550781 17 9C17 8.449219 16.550781 8 16 8 Z M 20 8C19.449219 8 19 8.449219 19 9C19 9.550781 19.449219 10 20 10C20.550781 10 21 9.550781 21 9C21 8.449219 20.550781 8 20 8 Z M 24 8C23.449219 8 23 8.449219 23 9C23 9.550781 23.449219 10 24 10C24.550781 10 25 9.550781 25 9C25 8.449219 24.550781 8 24 8 Z M 26 8L26 24L28 24L28 8 Z M 11 13L7 16L11 19L11 17L21 17L21 19L25 16L21 13L21 15L11 15 Z M 8 22C7.449219 22 7 22.449219 7 23C7 23.550781 7.449219 24 8 24C8.550781 24 9 23.550781 9 23C9 22.449219 8.550781 22 8 22 Z M 12 22C11.449219 22 11 22.449219 11 23C11 23.550781 11.449219 24 12 24C12.550781 24 13 23.550781 13 23C13 22.449219 12.550781 22 12 22 Z M 16 22C15.449219 22 15 22.449219 15 23C15 23.550781 15.449219 24 16 24C16.550781 24 17 23.550781 17 23C17 22.449219 16.550781 22 16 22 Z M 20 22C19.449219 22 19 22.449219 19 23C19 23.550781 19.449219 24 20 24C20.550781 24 21 23.550781 21 23C21 22.449219 20.550781 22 20 22 Z M 24 22C23.449219 22 23 22.449219 23 23C23 23.550781 23.449219 24 24 24C24.550781 24 25 23.550781 25 23C25 22.449219 24.550781 22 24 22Z"/></svg></button`)
                    toggleWideScreen.on('click', () => {
                        if (currentIsWidescreen()) {
                            $('.container').removeClass('widescreen');
                            localStorage.setItem('editor-widescreen', false);
                        } else {
                            $('.container').addClass('widescreen');
                            localStorage.setItem('editor-widescreen', true);
                        }
                        setOffsetLeft();
                    });
                    toggleDirection.after(toggleWideScreen);
                    if (currentIsWidescreen()) {
                        $('.container').addClass('widescreen');
                        setOffsetLeft();
                    }

                    function currentIsWidescreen() {
                        return (localStorage.getItem('editor-widescreen') || 'false') === 'true';
                    }
                });
            </script>
            <script src="<?php echo Util::pluginStatic('js', 'main.js'); ?>"></script>
            <script>
                (function () {
                    fetch("https://xiamp.net/archives/aaeditor-update-log.html").then(response => response.text())
                        .then(text => {
                            const doc = new DOMParser().parseFromString(text, 'text/html');
                            const firstNode = doc.querySelector('h2, h3');
                            if (!firstNode) {
                                return;
                            }
                            const updateLog = firstNode.nextElementSibling;
                            const prevNode = firstNode.previousElementSibling;
                            const updateLinkNode = prevNode ? prevNode.querySelector('a[href^="https://"]') : null;
                            const updateLinkText = prevNode ? (prevNode.textContent || '') : '';
                            let updateLink = 'https://xiamp.net/archives/aaeditor-is-another-typecho-editor-plugin.html';
                            if (updateLinkText.indexOf('<?php _e("最新版下载") ?>') !== -1 && updateLinkNode) {
                                try {
                                    const parsedUrl = new URL(updateLinkNode.getAttribute('href') || '', 'https://xiamp.net');
                                    if (parsedUrl.protocol === 'https:') {
                                        updateLink = parsedUrl.href;
                                    }
                                } catch (e) {
                                }
                            }
                            const serverVersion = parseVersion(firstNode.textContent || '');
                            if (!serverVersion) {
                                return;
                            }
                            const delay_notice_version = getCookie('aaeditor_delay_notice_version');
                            if (delay_notice_version && compareVersions(delay_notice_version, serverVersion) >= 0) {
                                return;
                            }
                            if (compareVersions(serverVersion, '<?php echo \TypechoPlugin\AAEditor\Plugin::version() ?>') > 0) {
                                const div = document.createElement('div');
                                div.className = 'aaeditor-update-log';
                                div.style.backgroundColor = '#fff';

                                const titleEl = document.createElement('div');
                                titleEl.className = 'update-log-title';
                                const strongEl = document.createElement('strong');
                                strongEl.append(document.createTextNode('<?php _e("AAEditor 有更新！"); ?>('));
                                const versionEl = document.createElement('span');
                                versionEl.style.color = 'red';
                                versionEl.textContent = serverVersion;
                                strongEl.append(versionEl, document.createTextNode(')'));
                                const delayEl = document.createElement('small');
                                delayEl.className = 'delay-no-more';
                                delayEl.textContent = '<?php _e("一周内隐藏提醒"); ?>';
                                titleEl.append(strongEl, delayEl);

                                const contentEl = document.createElement('div');
                                contentEl.className = 'update-log-content';
                                if (updateLog) {
                                    if (window.DOMPurify && typeof window.DOMPurify.sanitize === 'function') {
                                        const logWrapper = document.createElement('div');
                                        logWrapper.innerHTML = window.DOMPurify.sanitize(updateLog.outerHTML, {USE_PROFILES: {html: true}});
                                        contentEl.append(...Array.from(logWrapper.childNodes));
                                    } else {
                                        const fallbackEl = document.createElement('p');
                                        fallbackEl.textContent = updateLog.textContent || '';
                                        contentEl.append(fallbackEl);
                                    }
                                }
                                const downloadNode = document.createElement('a');
                                downloadNode.className = 'btn-download';
                                downloadNode.href = updateLink;
                                downloadNode.target = '_blank';
                                downloadNode.rel = 'noopener noreferrer';
                                downloadNode.textContent = '<?php _e("下载最新版") ?>';
                                contentEl.append(downloadNode);

                                const progressEl = document.createElement('div');
                                progressEl.className = 'progress-bar';

                                div.append(titleEl, contentEl, progressEl);
                                document.body.appendChild(div);
                                delayEl.addEventListener('click', function () {
                                    removeElWithFadeOut(div, serverVersion);
                                });
                                setTimeout(() => {
                                    removeElWithFadeOut(div);
                                }, 5000);
                            }
                        })
                        .catch(() => {});

                    function removeElWithFadeOut(el, delay_notice_version) {
                        // cookie 插入 nerver_notice_version
                        if (delay_notice_version) {
                            setCookie('aaeditor_delay_notice_version', delay_notice_version, 7);
                        }
                        $(el).fadeOut(500, function () {
                            $(el).remove();
                        })
                    }

                    function setCookie(name, value, days) {
                        let expires = "";
                        if (days) {
                            const date = new Date();
                            date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
                            expires = "; expires=" + date.toUTCString();
                        }
                        document.cookie = name + "=" + (value || "") + expires + "; path=/";
                    }

                    function getCookie(name) {
                        const nameEQ = name + "=";
                        const ca = document.cookie.split(';');
                        for (let i = 0; i < ca.length; i++) {
                            let c = ca[i];
                            while (c.charAt(0) === ' ') c = c.substring(1, c.length);
                            if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length, c.length);
                        }
                        return null;
                    }

                    function parseVersion(text) {
                        const match = String(text).match(/\d+(?:\.\d+){1,3}/);
                        return match ? match[0] : '';
                    }

                    function compareVersions(serverVersion, currentVersion) {
                        const serverVersionArray = serverVersion.split('.');
                        const currentVersionArray = currentVersion.split('.');
                        const minLength = Math.min(serverVersionArray.length, currentVersionArray.length);

                        for (let i = 0; i < minLength; i++) {
                            const a = parseInt(serverVersionArray[i]);
                            const b = parseInt(currentVersionArray[i]);
                            if (a > b) {
                                return 1;
                            } else if (a < b) {
                                return -1;
                            }
                        }

                        if (serverVersionArray.length > currentVersionArray.length) {
                            for (let j = minLength; j < serverVersionArray.length; j++) {
                                if (parseInt(serverVersionArray[j]) !== 0) {
                                    return 1;
                                }
                            }
                            return 0;
                        } else if (serverVersionArray.length < currentVersionArray.length) {
                            for (let j = minLength; j < currentVersionArray.length; j++) {
                                if (parseInt(currentVersionArray[j]) !== 0) {
                                    return -1;
                                }
                            }
                            return 0;
                        }

                        return 0;
                    }
                })()
            </script>
            <style>
                .aaeditor-update-log {
                    position: fixed;
                    right: 40px;
                    top: 40px;
                    border: 1px solid rgba(0, 0, 0, 0.175);
                    overflow: hidden;
                    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
                    background-color: #fff;
                }

                .aaeditor-update-log .update-log-title {
                    display: flex;
                    align-items: center;
                    padding: 0.25em 0.75em;
                    color: rgba(33, 37, 41, 0.75);
                    background-color: rgba(255, 255, 255, 0.85);
                    background-clip: padding-box;
                }

                .aaeditor-update-log .update-log-title .delay-no-more {
                    margin-inline-start: auto;
                    transition: color .2s;
                    cursor: pointer;
                }

                .aaeditor-update-log .update-log-title .delay-no-more:hover {
                    color: #0d6efd;
                }

                .aaeditor-update-log .update-log-content {
                    padding: 0.5em 0.75em;
                }

                .aaeditor-update-log .update-log-content ol {
                    margin: 0;
                    padding-left: 20px;
                }

                .aaeditor-update-log .update-log-content .btn-download {
                    margin-block-start: .5em;
                    padding: .25em .5em;
                    font-size: .875em;
                    color: #fff;
                    background-color: #0d6efd;
                    border-radius: .25em;
                    display: inline-flex;
                    align-items: center;
                    border: 1px solid #0d6efd;
                    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.15), 0 1px 1px rgba(0, 0, 0, 0.075);
                    transition: color .15s ease-in-out, background-color .15s ease-in-out, border-color .15s ease-in-out, box-shadow .15s ease-in-out;
                }

                .aaeditor-update-log .update-log-content .btn-download:hover {
                    background-color: #0b5ed7;
                    border-color: #0a58ca;
                    text-decoration: none;
                }

                .aaeditor-update-log .update-log-content .btn-download:focus {
                    box-shadow: 0 0 0 0.25rem rgba(49, 132, 253, .5);
                }

                .aaeditor-update-log .update-log-content .btn-download:active {
                    box-shadow: inset 0 3px 5px rgba(0, 0, 0, 0.125);
                    border-color: #0a53be;
                    background-color: #0a58ca;
                }

                @keyframes progress-bar-stripes {
                    to {
                        transform: translateX(-100%);
                    }
                }

                .aaeditor-update-log .progress-bar {
                    height: 3px;
                    background-color: #0d6efd;
                    animation: progress-bar-stripes 5s linear forwards;
                }
            </style>
            <link rel="stylesheet"
                  href="<?php echo Util::parseJSD('https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css') ?>">
            <?php
            if (Util::pluginOption('XMathJaxSupport', 'on') === 'on') {
                $refreshScript = <<<'JS'
$('body').on('XEditorPreviewEnd', async () => {
    try {
        const previewArea = document.getElementById('wmd-preview-aaeditor');
        await window.AAEditorMathSource?.typeset(previewArea || document.body);
    } catch (e) {
    }
});
JS;
                self::renderMathJaxSupport($refreshScript);
            }
            require_once self::pluginDir('assets/dist/js/editor-js.php');
        }
    }

    public static function markdown($text): string
    {
        $markdown = new HyperDown();
        return $markdown->makeHtml($text);
    }

    /**
     * 内容处理
     * @param $text
     * @param $archive
     * @param $last
     * @return string
     * @throws \Typecho\Db\Exception
     * @throws \Typecho\Plugin\Exception
     * @throws \Typecho\Widget\Exception
     */
    public static function contentEx($text, $archive, $last): string
    {
        if ($last) $text = $last;

        // 隐藏代码块
        $blocks = [];
        $text = self::protectCodeBlocks($text, $blocks);

        // Markdown 增强
        if (strpos($text, '[x]') !== false || strpos($text, '[ ]') !== false) {
            $text = strtr($text, array(
                "[x]" => '<input type="checkbox" class="x-checkbox" checked disabled /><label class="x-checkbox-label"></label>',
                "[ ]" => '<input type="checkbox" class="x-checkbox" disabled /><label class="x-checkbox-label"></label>'
            ));
        }

        $text = self::processFencesBlock($text, $archive);

        // 还原代码块
        $text = strtr($text, $blocks);

        return $text;
    }

    /**
     * 摘要处理
     */
    public static function excerptEx($text, $archive, $last): string
    {
        if ($last) $text = $last;
        // 隐藏代码块
        $blocks = [];
        $text = self::protectCodeBlocks($text, $blocks);

        // Markdown 增强
        if (strpos($text, '[x]') !== false || strpos($text, '[ ]') !== false) {
            $text = strtr($text, array(
                "[x]" => '【已完成】',
                "[ ]" => '【未完成】'
            ));
        }

        // Fences 去除默认标题
        $text = self::processFencesBlock($text, $archive, true);

        // 还原代码块
        $text = strtr($text, $blocks);

        if (false !== strpos($text, '[hide')) {
            $pattern = "(?s)<(?:pre[^<]*>.*?<\/pre>|code\b[^>]*>.*?<\/code>)(*SKIP)(*F)|\[hide](.*?)\[\/hide]";
            $text = preg_replace("/$pattern/ism", '【内容回复可见】', $text);
        }
        return $text;
    }

    private static function protectCodeBlocks(string $text, array &$blocks): string
    {
        // 随机标识防止原文经 DOM 规范化后伪造占位符，再检查显式碰撞。
        $decodedText = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        do {
            $prefix = '__AAEDITOR_CODE_' . bin2hex(random_bytes(16)) . '_';
        } while (strpos($text, $prefix) !== false || strpos($decodedText, $prefix) !== false);
        return preg_replace_callback('/(?:<pre\b[^>]*>.*?<\/pre>|<code\b[^>]*>.*?<\/code>)/ism', function ($match) use (&$blocks, $prefix) {
            $holder = '<pre>' . $prefix . count($blocks) . '__</pre>';
            $blocks[$holder] = $match[0];
            return $holder;
        }, $text);
    }

    /**
     * 获取插件资源 URL
     *
     * @param string $uri URI 相对于插件目录的资源相对目录
     * @return string 获取插件资源的 URL
     */
    public static function pluginUrl(string $uri = ""): string
    {
        return Common::url($uri, Helper::options()->pluginUrl . '/AAEditor');
    }

    /**
     * 获取模块资源 URL
     *
     * @param string $moduleName 模块目录名
     * @param string $uri 资源相对路径
     * @return string
     */
    public static function moduleUrl(string $moduleName, string $uri = ''): string
    {
        $relative_path = Common::url(Common::url($uri, $moduleName), 'Modules');
        $absolute_path = Common::url($relative_path, dirname(__FILE__));
        if (is_file($absolute_path)) {
            return self::pluginUrl($relative_path . '?h=' . md5($absolute_path));
        }
        return self::pluginUrl($relative_path);
    }

    /**
     * 收集 Manifest 数据
     *
     * @return void
     */
    public static function collectManifest()
    {
        $manifestPath = self::pluginDir('assets/dist/mix-manifest.json');
        $manifest = [];
        if (is_file($manifestPath)) {
            try {
                $manifest = json_decode(file_get_contents($manifestPath), true);
            } catch (\Exception $e) {
            }
        }
        self::$manifest = $manifest;
    }

    /**
     * 获取静态资源 URL
     *
     * @param string $type 资源类型 js/css
     * @param string $path
     * @return string
     */
    public static function pluginStatic(string $type, string $path): string
    {
        $uri = '/' . Common::url($path, $type);
        if (array_key_exists($uri, self::$manifest ?? [])) {
            $uri = self::$manifest[$uri];
        } else {
            $absolutePath = Util::pluginDir('assets/dist' . $uri);
            if (is_file($absolutePath)) {
                $uri .= '?h=' . md5_file($absolutePath);
            }
        }
        return self::pluginUrl('assets/dist/' . $uri);
    }

    /**
     * 获取本地镜像路径
     *
     * @Date 2024/8/19
     * @param string $uri 相对路径
     * @return string
     */
    public static function pluginMirror(string $uri): string
    {
        return Common::url($uri, self::pluginUrl('assets/mirror/'));
    }

    /**
     * 获取插件资源文件具体路径
     * @param string $uri 相对于插件目录的资源相对路径
     * @return string 资源绝对路径
     */
    public static function pluginDir(string $uri = ""): string
    {
        $uri = ltrim(str_replace("/", "\\", $uri), "/\\");
        $pluginDir = str_replace("/", "\\", rtrim(Helper::options()->pluginDir, "/\\") . '/AAEditor');
        return str_replace("\\", DIRECTORY_SEPARATOR, $pluginDir . '\\' . $uri);
    }

    /**
     * 获取插件配置
     *
     * @param String $key 关键字
     * @param mixed $default 默认值
     * @return mixed
     * @throws Exception
     */
    public static function pluginOption(string $key, $default = null)
    {
        try {
            $value = Helper::options()->plugin('AAEditor')->$key;
        } catch (Exception $e) {
            return $default;
        }

        return $value !== null ? $value : $default;
    }

    /**
     * 获取 JSD 资源链接
     *
     * @param string $url 资源链接
     * @return string
     */
    public static function parseJSD(string $url): string
    {
        try {
            $mirror = self::pluginOption('XJsdelivrMirror', 'local');
        } catch (Exception $e) {
            $mirror = 'local';
        }

        if ($mirror === 'local') {
            if (rtrim($url, '/') === 'https://cdn.jsdelivr.net/gh/highlightjs/cdn-release@11/build/styles') {
                return str_replace('https://cdn.jsdelivr.net/gh/highlightjs/cdn-release@11/build/styles', self::pluginStatic('css', 'highlight.js'), $url);
            } else if (array_key_exists($url, self::$staticMap)) {
                return self::pluginMirror(self::$staticMap[$url]);
            }
        } else {
            return preg_replace("/((https?:)?)\/\/cdn\.jsdelivr\.net/", $mirror, $url);
        }
        return $url;
    }

    /**
     * 截断文本
     * @param string $text 需要截断的文本
     * @param int $length 长度
     * @param string $trim 结尾
     * @return string
     */
    public static function subStr(string $text, int $length = 120, string $trim = '...'): string
    {
        return Common::fixHtml(Common::subStr($text, 0, $length, $trim));
    }

    /**
     * 通过反射获取内部变量
     *
     * @param mixed $object
     * @param string $name
     * @return mixed
     * @throws \ReflectionException
     */
    public static function reflectGetValue($object, string $name)
    {
        $reflect = new ReflectionClass($object);
        $property = $reflect->getProperty($name);
        $property->setAccessible(true);
        return $property->getValue($object);
    }

    /**
     * 规范化 Highlight.js 样式文件名（将历史 .min.css 归一化为 .css）
     * @param string $filename
     * @return string
     */
    public static function normalizeHljsCss(string $filename): string
    {
        return preg_replace('/\.min\.css$/i', '.css', $filename);
    }

    /**
     * 列出所有 Highlight.js 的样式文件
     * @return array
     */
    public static function listHljsCss(): array
    {
        $cssFiles = [];
        $cssPath = Util::pluginDir('assets/dist/css/highlight.js');
        if (DIRECTORY_SEPARATOR === "\\") {
            $cssPath = str_replace("/", "\\", $cssPath);
        } else {
            $cssPath = str_replace("\\", "/", $cssPath);
        }
        $files = glob($cssPath . DIRECTORY_SEPARATOR . '*') ?: [];
        $files = array_filter($files, function ($path) {
            return preg_match("/(?<!\.min)\.css$/i", $path);
        });
        $base16 = glob($cssPath . DIRECTORY_SEPARATOR . 'base16' . DIRECTORY_SEPARATOR . '*') ?: [];
        $base16 = array_filter($base16, function ($path) {
            return preg_match("/(?<!\.min)\.css$/i", $path);
        });
        $files = array_merge($files, $base16);
        foreach ($files as $file) {
            $_tf = explode(DIRECTORY_SEPARATOR, $file);
            $file = array_pop($_tf);
            if (array_pop($_tf) === "base16") {
                $cssFiles['base16/' . $file] = str_replace('.css', '', $file);
            } else {
                $cssFiles[$file] = str_replace('.css', '', $file);
            }
        }
        asort($cssFiles);
        return $cssFiles;
    }

    /**
     * 增加一个假工具条，给适配原生编辑的的插件增加插入点
     *
     * @param Contents\Post\Edit|Contents\Page\Edit $single
     * @return void
     */
    public static function fakeToolbar($single)
    {
        ?>
        <script>
            let p = document.querySelector('.url-slug').nextElementSibling;
            let toolbar = p.parentNode.insertBefore($C('div', {
                class: 'editor hidden',
                id: 'wmd-button-bar'
            }), p);

            toolbar.appendChild($C('div', {
                id: 'wmd-button-row',
                class: 'wmd-button-row'
            }));

            function $C(tag = 'div', attrs = {}, skipAttrs = []) {
                if (tag) {
                    let el = document.createElement(tag);
                    for (let a in attrs) {
                        if (skipAttrs.includes(a)) continue;
                        el.setAttribute(a, attrs[a]);
                    }
                    return el;
                }
            }
        </script>
    <?php }

    /**
     * 对象转 HTML
     *
     * @param mixed $widget
     * @param String $template
     * @return string
     */
    public static function toString($widget, string $template): string
    {
        return preg_replace_callback(
            "/\{([_a-z0-9]+)\}/i",
            function ($matches) use ($widget) {
                return $widget->{$matches[1]};
            },
            $template
        );
    }


    public static function processFencesBlock($text, $archive, $isExcerpt = false)
    {
        // 1. 预检查
        $hasGridFence = strpos($text, 'fence-grid') !== false;
        $hasPassFence = strpos($text, 'fence-pass-comment') !== false;
        $hasMasonryFence = strpos($text, 'fence-masonry') !== false;
        if (!$hasGridFence && !$hasPassFence && !$hasMasonryFence) {
            return $text;
        }

        $previousLibxmlErrors = libxml_use_internal_errors(true);
        try {
            // 创建 DOMDocument 对象
            $dom = new DOMDocument();
            if (!@$dom->loadHTML('<?xml encoding="UTF-8">' . $text, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD)) {
                libxml_clear_errors();
                return $text;
            }

            // 创建 XPath 对象
            $xpath = new DOMXPath($dom);
            $fencePassElements = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' fence-pass-comment ')]");

            if ($hasGridFence) {
                self::normalizeGridFenceContent($dom, $xpath);
            }

            if ($hasMasonryFence) {
                self::normalizeMasonryFenceContent($dom, $xpath);
            }

            if (!$hasPassFence || $fencePassElements->length === 0) {
                $modifiedHtml = $dom->saveHTML();
                libxml_clear_errors();
                return substr($modifiedHtml, 23);
            }

            if ($fencePassElements->length === 0) {
                return $text;
            }

            // 2. 处理 $isExcerpt = true 的情况
            if ($isExcerpt) {
                foreach ($fencePassElements as $element) {
                    // 摘要始终隐藏整个区块，避免嵌套内容或缺少内容容器时泄露正文。
                    if ($element->parentNode) {
                        $element->parentNode->replaceChild($dom->createTextNode('【内容回复可见】'), $element);
                    }
                }
                $modifiedHtml = $dom->saveHTML();
                libxml_clear_errors();
                return substr($modifiedHtml, 23);
            }

            // 3. 默认情况（$isExcerpt = false）
            $user = User::alloc();
            $db = Db::get();
            $hasPermission = $user->pass('administrator', true);
            if (!$hasPermission) {
                $commentId = $user->hasLogin() ? null : self::getRememberedCommentId((int) $archive->cid);
                if ($user->hasLogin() || $commentId !== null) {
                    $select = $db->select()->from('table.comments')
                        ->where('cid = ?', $archive->cid)
                        ->where('type = ?', 'comment')
                        ->where('status = ?', 'approved')
                        ->limit(1);
                    if ($user->hasLogin()) {
                        $select->where('authorId = ?', $user->uid);
                    } else {
                        $select->where('coid = ?', $commentId);
                    }
                    if ($db->fetchRow($select)) {
                        $hasPermission = true;
                    }
                }
            }

            foreach ($fencePassElements as $element) {
                $titleNode = $xpath->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' fence-title ')]", $element)->item(0);
                if ($titleNode) {
                    $title = $titleNode->textContent;
                    if (strtoupper($title) === 'PASS') {
                        while ($titleNode->firstChild) {
                            $titleNode->removeChild($titleNode->firstChild);
                        }
                        $newTitleText = $dom->createTextNode(_t("回复可见"));
                        $titleNode->appendChild($newTitleText);
                    }
                }
                if (!$hasPermission) {
                    $contentNode = $xpath->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' fence-content ')]", $element)->item(0);
                    if ($contentNode) {
                        $contentNode->setAttribute('class', $contentNode->getAttribute('class') . ' text-center');
                        $replacementHtml = _t('此处内容已隐藏，<a href="%s">回复并审核通过后</a>可见', htmlspecialchars($archive->permalink . '#comments', ENT_QUOTES, 'UTF-8'));
                        while ($contentNode->firstChild) {
                            $contentNode->removeChild($contentNode->firstChild);
                        }
                        $fragment = $dom->createDocumentFragment();
                        @$fragment->appendXML($replacementHtml);
                        $contentNode->appendChild($fragment);
                    }
                }
            }

            // 4. 输出修改后的 HTML
            $modifiedHtml = $dom->saveHTML();
            libxml_clear_errors();
            return substr($modifiedHtml, 23);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlErrors);
        }
    }

    public static function rememberCommentPermission($comment): void
    {
        $cid = (int) $comment->cid;
        $coid = (int) $comment->coid;
        if ($cid <= 0 || $coid <= 0) {
            throw new Exception(_t('无法获取评论授权所需的文章或评论编号'));
        }
        $expires = time() + 30 * 86400;
        $payload = $cid . ':' . $coid . ':' . $expires;
        Cookie::set('__aaeditor_comment_' . $cid, $payload . ':' . self::signCommentPermission($payload), $expires);
    }

    private static function signCommentPermission(string $payload): string
    {
        $secret = Helper::options()->secret;
        if (!is_string($secret) || $secret === '') {
            throw new Exception(_t('缺少 Typecho 站点密钥，无法验证评论授权'));
        }
        return hash_hmac('sha256', 'aaeditor-pass-comment:' . $payload, $secret);
    }

    private static function getRememberedCommentId(int $cid): ?int
    {
        $token = Cookie::get('__aaeditor_comment_' . $cid);
        if (!is_string($token) || !preg_match('/^([1-9][0-9]*):([1-9][0-9]*):([1-9][0-9]*):([a-f0-9]{64})$/D', $token, $parts)) {
            return null;
        }
        if ($parts[1] !== (string) $cid || (int) $parts[3] <= time()) {
            return null;
        }
        $payload = $parts[1] . ':' . $parts[2] . ':' . $parts[3];
        return hash_equals(self::signCommentPermission($payload), $parts[4]) ? (int) $parts[2] : null;
    }

    private static function normalizeMasonryFenceContent(DOMDocument $dom, DOMXPath $xpath): void
    {
        $masonryElements = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' fence-masonry ')]");
        foreach ($masonryElements as $element) {
            $contentNode = $xpath->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' fence-content ')]", $element)->item(0);
            if (!$contentNode || $xpath->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' masonry-wrapper ')]", $contentNode)->length > 0) {
                continue;
            }

            $items = self::extractMasonryItems($contentNode);
            if (!$items) {
                continue;
            }

            while ($contentNode->firstChild) {
                $contentNode->removeChild($contentNode->firstChild);
            }

            $wrapper = $dom->createElement('div');
            $wrapper->setAttribute('class', 'masonry-wrapper');

            foreach ($items as $nodes) {
                $item = $dom->createElement('div');
                $item->setAttribute('class', 'masonry-item');

                $inner = $dom->createElement('div');
                $inner->setAttribute('class', 'masonry-item-inner');

                foreach ($nodes as $node) {
                    $inner->appendChild($dom->importNode($node, true));
                }

                $item->appendChild($inner);
                $wrapper->appendChild($item);
            }

            $contentNode->appendChild($wrapper);
        }
    }

    private static function normalizeGridFenceContent(DOMDocument $dom, DOMXPath $xpath): void
    {
        $gridElements = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' fence-grid ')]");
        foreach ($gridElements as $element) {
            $contentNode = $xpath->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' fence-content ')]", $element)->item(0);
            if (!$contentNode) {
                continue;
            }

            $replacementNodes = [];
            $hasWrappedParagraph = false;

            foreach (iterator_to_array($contentNode->childNodes) as $child) {
                if ($child->nodeType === XML_TEXT_NODE && trim($child->textContent) === '') {
                    continue;
                }

                if ($child->nodeType === XML_ELEMENT_NODE && strtolower($child->nodeName) === 'p') {
                    $hasWrappedParagraph = true;
                    foreach (iterator_to_array($child->childNodes) as $paragraphChild) {
                        if ($paragraphChild->nodeType === XML_TEXT_NODE && trim($paragraphChild->textContent) === '') {
                            continue;
                        }
                        if ($paragraphChild->nodeType === XML_ELEMENT_NODE && strtolower($paragraphChild->nodeName) === 'br') {
                            continue;
                        }
                        $replacementNodes[] = $paragraphChild->cloneNode(true);
                    }
                    continue;
                }

                if ($child->nodeType === XML_ELEMENT_NODE && strtolower($child->nodeName) === 'br') {
                    continue;
                }

                $replacementNodes[] = $child->cloneNode(true);
            }

            if (!$hasWrappedParagraph) {
                continue;
            }

            while ($contentNode->firstChild) {
                $contentNode->removeChild($contentNode->firstChild);
            }

            foreach ($replacementNodes as $node) {
                $contentNode->appendChild($dom->importNode($node, true));
            }
        }
    }

    private static function extractMasonryItems($contentNode): array
    {
        $items = [];
        $textBuffer = [];

        foreach (iterator_to_array($contentNode->childNodes) as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                if (trim($child->textContent) === '') {
                    if (self::masonryNodesHaveContent($textBuffer)) {
                        $items[] = $textBuffer;
                    }
                    $textBuffer = [];
                    continue;
                }

                $textBuffer[] = $child->cloneNode(true);
                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tagName = strtolower($child->nodeName);
            if ($tagName === 'br') {
                if (self::masonryNodesHaveContent($textBuffer)) {
                    $items[] = $textBuffer;
                }
                $textBuffer = [];
                continue;
            }

            if ($tagName === 'p') {
                if (self::masonryNodesHaveContent($textBuffer)) {
                    $items[] = $textBuffer;
                    $textBuffer = [];
                }

                $paragraphNodes = [];
                foreach (iterator_to_array($child->childNodes) as $paragraphChild) {
                    $paragraphNodes[] = $paragraphChild->cloneNode(true);
                }

                if (self::masonryNodesHaveContent($paragraphNodes)) {
                    $items[] = $paragraphNodes;
                }
                continue;
            }

            if (self::masonryNodesHaveContent($textBuffer)) {
                $items[] = $textBuffer;
                $textBuffer = [];
            }

            $items[] = [$child->cloneNode(true)];
        }

        if (self::masonryNodesHaveContent($textBuffer)) {
            $items[] = $textBuffer;
        }

        return $items;
    }

    private static function masonryNodesHaveContent(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if ($node->nodeType === XML_ELEMENT_NODE) {
                return true;
            }

            if ($node->nodeType === XML_TEXT_NODE && trim($node->textContent) !== '') {
                return true;
            }
        }

        return false;
    }
}
