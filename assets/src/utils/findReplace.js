export default class FindReplace {
    constructor(editor) {
        this.editor = editor;
        this.textarea = editor.textarea;
        this.panel = null;
        this.findInput = null;
        this.replaceInput = null;
        this.count = null;
        this.currentIndex = -1;
        this.matches = [];
        this.caseSensitive = false;
        this.replaceExpanded = false;
        this.lastQuery = '';
        this.previousFocus = null;
        this.highlight = null;
        this.highlightContent = null;
        this.updateVersion = 0;
        this.boundKeydown = this.handleKeydown.bind(this);
        this.boundInput = () => this.update(true);
        this.boundHistoryKeydown = (event) => {
            if ((event.ctrlKey || event.metaKey) && ['z', 'y'].includes(event.key.toLowerCase())) {
                requestAnimationFrame(() => this.update(true));
            }
        };
        this.textarea.on('input', this.boundInput);
        this.textarea.on('keydown', this.boundHistoryKeydown);
        document.addEventListener('keydown', this.boundKeydown);
        const element = this.textarea.getInstance();
        element.addEventListener('scroll', () => {
            if (this.highlight) {
                this.highlight.scrollTop = element.scrollTop;
                this.highlight.scrollLeft = element.scrollLeft;
            }
        });
    }

    mount() {
        if (this.panel) return;
        this.panel = document.createElement('div');
        this.panel.id = 'aa-find-replace';
        const button = (name, label, path, state = '') => `
            <button type="button" class="aa-${name}" title="${label}" aria-label="${label}" ${state}>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="${path}"/>
                </svg>
            </button>`;
        this.panel.innerHTML = `
            <div class="aa-find-row">
                ${button('find-toggle', '展开替换', 'M9 6l6 6-6 6', 'aria-expanded="false"')}
                <input class="aa-find-input" type="text" autocomplete="off" placeholder="查找">
                ${button('find-case', '区分大小写', 'M2 18 7 5l5 13M4 13h6M21 10v8M21 14a3.5 4 0 1 1-7 0 3.5 4 0 1 1 7 0', 'aria-pressed="false"')}
                <span class="aa-find-count">0/0</span>
                ${button('find-prev', '上一个', 'M12 20V4m-7 7 7-7 7 7')}
                ${button('find-next', '下一个', 'M12 4v16m-7-7 7 7 7-7')}
                ${button('find-close', '关闭', 'M5 5l14 14M5 19 19 5')}
            </div>
            <div class="aa-replace-row">
                <input class="aa-replace-input" type="text" autocomplete="off" placeholder="替换">
                ${button('replace-current', '替换当前', 'M3 3h8v6H3zM13 15h8v6h-8zM6 12v6h4m-3-3 3 3-3 3')}
                ${button('replace-all', '全部替换', 'M3 3h7v6H3zM14 3h7v6h-7zM14 15h7v6h-7zM6 12v6h5m-3-3 3 3-3 3')}
            </div>`;
        const editArea = this.editor.textarea.getInstance().closest('.edit-area');
        this.editArea = editArea;
        editArea.appendChild(this.panel);
        this.createHighlightLayer(editArea);
        this.findInput = this.panel.querySelector('.aa-find-input');
        this.replaceInput = this.panel.querySelector('.aa-replace-input');
        this.count = this.panel.querySelector('.aa-find-count');
        this.panel.querySelector('.aa-find-toggle').addEventListener('click', () => this.toggleReplace());
        this.panel.querySelector('.aa-find-case').addEventListener('click', (event) => {
            this.caseSensitive = !this.caseSensitive;
            event.currentTarget.setAttribute('aria-pressed', String(this.caseSensitive));
            this.update();
        });
        this.panel.querySelector('.aa-find-prev').addEventListener('click', () => this.findPrevious());
        this.panel.querySelector('.aa-find-next').addEventListener('click', () => this.findNext());
        this.panel.querySelector('.aa-find-close').addEventListener('click', () => this.close());
        this.panel.querySelector('.aa-replace-current').addEventListener('click', () => this.replaceCurrent());
        this.panel.querySelector('.aa-replace-all').addEventListener('click', () => this.replaceAll());
        this.findInput.addEventListener('input', () => this.update());
        this.findInput.addEventListener('keydown', (event) => this.handleInputKeydown(event));
        this.replaceInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.replaceCurrent();
            }
        });
    }

    createHighlightLayer(editArea) {
        this.highlight = document.createElement('div');
        this.highlight.className = 'aa-find-highlight-layer';
        this.highlight.setAttribute('aria-hidden', 'true');
        this.highlightContent = document.createElement('div');
        this.highlight.appendChild(this.highlightContent);
        editArea.appendChild(this.highlight);
        this.syncHighlightBounds();
        const textarea = this.textarea.getInstance();
        const syncScroll = () => {
            this.highlight.scrollTop = textarea.scrollTop;
            this.highlight.scrollLeft = textarea.scrollLeft;
        };
        textarea.addEventListener('scroll', syncScroll);
        window.addEventListener('resize', () => this.syncHighlightBounds());
    }

    syncHighlightBounds() {
        if (!this.highlight) return;
        const element = this.textarea.getInstance();
        const containerRect = this.editArea.getBoundingClientRect();
        const elementRect = element.getBoundingClientRect();
        this.highlight.style.top = `${elementRect.top - containerRect.top}px`;
        this.highlight.style.left = `${elementRect.left - containerRect.left}px`;
        const styles = getComputedStyle(element);
        const borderWidth = parseFloat(styles.borderLeftWidth) + parseFloat(styles.borderRightWidth);
        const borderHeight = parseFloat(styles.borderTopWidth) + parseFloat(styles.borderBottomWidth);
        this.highlight.style.width = `${element.clientWidth + borderWidth}px`;
        this.highlight.style.height = `${element.clientHeight + borderHeight}px`;
        [
            'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'lineHeight',
            'letterSpacing', 'wordSpacing', 'textIndent', 'textAlign', 'direction',
            'whiteSpace', 'overflowWrap', 'tabSize', 'paddingTop', 'paddingRight',
            'paddingBottom', 'paddingLeft', 'borderTopWidth', 'borderRightWidth',
            'borderBottomWidth', 'borderLeftWidth', 'borderStyle', 'boxSizing'
        ].forEach((property) => {
            this.highlight.style[property] = styles[property];
        });
    }

    updateHighlight(snapshot) {
        this.syncHighlightBounds();
        if (!this.highlightContent) return;
        const {query, content, matches, currentIndex, version} = snapshot;
        const render = () => {
            if (version !== this.updateVersion) return;
            if (!query) {
                this.editArea?.classList.remove('aa-find-has-matches');
                this.highlightContent.innerHTML = this.escape(content) + '\n';
            } else {
                let cursor = 0;
                const pieces = [];
                this.editArea?.classList.toggle('aa-find-has-matches', matches.length > 0);
                matches.forEach((match, index) => {
                    pieces.push(this.escape(content.slice(cursor, match.start)));
                    pieces.push(`<mark class="aa-find-match${index === currentIndex ? ' current' : ''}">${this.escape(content.slice(match.start, match.end))}</mark>`);
                    cursor = match.end;
                });
                pieces.push(this.escape(content.slice(cursor)));
                this.highlightContent.innerHTML = pieces.join('') + '\n';
            }
            const element = this.textarea.getInstance();
            this.highlight.scrollTop = element.scrollTop;
            this.highlight.scrollLeft = element.scrollLeft;
        };
        requestAnimationFrame(render);
    }

    escape(value) {
        return String(value).replace(/[&<>"']/g, (character) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[character]));
    }

    open(showReplace = false) {
        this.mount();
        this.previousFocus = document.activeElement;
        this.panel.hidden = false;
        this.editArea?.classList.add('aa-find-open');
        this.highlight?.classList.add('visible');
        if (showReplace && !this.replaceExpanded) this.toggleReplace();
        const selected = this.textarea.getSelectedText();
        if (selected && !this.findInput.value) this.findInput.value = selected;
        this.update();
        this.findInput.focus();
        this.findInput.select();
    }

    close() {
        if (!this.panel) return;
        this.updateVersion += 1;
        this.panel.hidden = true;
        this.editArea?.classList.remove('aa-find-open', 'aa-find-has-matches');
        this.highlight?.classList.remove('visible');
        const target = this.previousFocus === this.findInput || this.previousFocus === this.replaceInput
            ? this.textarea.getInstance()
            : this.previousFocus;
        target?.focus();
    }

    toggleReplace() {
        this.replaceExpanded = !this.replaceExpanded;
        this.panel.classList.toggle('replace-expanded', this.replaceExpanded);
        const toggle = this.panel.querySelector('.aa-find-toggle');
        toggle.title = this.replaceExpanded ? '收起替换' : '展开替换';
        toggle.setAttribute('aria-label', toggle.title);
        toggle.setAttribute('aria-expanded', String(this.replaceExpanded));
    }

    getMatches(query = this.findInput?.value || '', content = this.textarea.getContent()) {
        if (!query) return [];
        const matches = [];
        let start = 0;
        const source = this.caseSensitive ? content : content.toLocaleLowerCase();
        const needle = this.caseSensitive ? query : query.toLocaleLowerCase();
        while (start <= source.length - needle.length) {
            const index = source.indexOf(needle, start);
            if (index < 0) break;
            matches.push({start: index, end: index + query.length});
            start = index + Math.max(query.length, 1);
        }
        return matches;
    }

    update(preserveSelection = false) {
        if (!this.panel || this.panel.hidden) return;
        const version = ++this.updateVersion;
        this.lastQuery = this.findInput.value;
        const query = this.lastQuery;
        const content = this.textarea.getContent();
        this.matches = this.getMatches(query, content);
        const selectionStart = this.textarea.getInstance().selectionStart;
        const selectedIndex = this.matches.findIndex((match) =>
            selectionStart >= match.start && selectionStart <= match.end
        );
        this.currentIndex = selectedIndex >= 0 ? selectedIndex : (this.matches.length ? 0 : -1);
        this.updateHighlight({
            query,
            content,
            matches: this.matches,
            currentIndex: this.currentIndex,
            version
        });
        this.updateCount();
        if (this.matches.length && selectedIndex < 0 && !preserveSelection) this.selectMatch(this.currentIndex);
    }

    updateCount() {
        if (!this.count) return;
        this.count.textContent = this.matches.length
            ? `${this.currentIndex + 1}/${this.matches.length}`
            : '0/0';
        this.panel.classList.toggle('has-no-match', !!this.lastQuery && !this.matches.length);
    }

    findNext() {
        if (!this.matches.length) return this.update();
        this.currentIndex = (this.currentIndex + 1) % this.matches.length;
        this.selectMatch(this.currentIndex);
    }

    findPrevious() {
        if (!this.matches.length) return this.update();
        this.currentIndex = (this.currentIndex - 1 + this.matches.length) % this.matches.length;
        this.selectMatch(this.currentIndex);
    }

    selectMatch(index) {
        const match = this.matches[index];
        if (!match) return;
        const element = this.textarea.getInstance();
        element.setSelectionRange(match.start, match.end);
        this.scrollToMatch(match.start);
        const version = ++this.updateVersion;
        this.updateHighlight({
            query: this.findInput?.value || '',
            content: this.textarea.getContent(),
            matches: this.matches,
            currentIndex: this.currentIndex,
            version
        });
        this.updateCount();
    }

    scrollToMatch(position) {
        const element = this.textarea.getInstance();
        const before = element.value.slice(0, position);
        const line = before.split('\n').length - 1;
        const lineHeight = parseFloat(getComputedStyle(element).lineHeight) || 24;
        const target = Math.max(0, line * lineHeight - element.clientHeight / 3);
        element.scrollTop = target;
        if (this.highlight) {
            this.highlight.scrollTop = element.scrollTop;
            this.highlight.scrollLeft = element.scrollLeft;
        }
    }

    replaceCurrent() {
        if (!this.matches.length) return;
        const match = this.matches[this.currentIndex];
        const replacement = this.replaceInput.value;
        const content = this.textarea.getContent();
        const nextContent = content.slice(0, match.start) + replacement + content.slice(match.end);
        this.textarea.executeAndAddUndoStack('setContent', nextContent);
        this.findInput.focus();
        this.matches = this.getMatches(this.findInput.value);
        if (this.matches.length) {
            this.currentIndex = Math.min(this.currentIndex, this.matches.length - 1);
            this.selectMatch(this.currentIndex);
        } else {
            this.currentIndex = -1;
            this.updateCount();
        }
    }

    replaceAll() {
        if (!this.matches.length) return;
        const query = this.findInput.value;
        const replacement = this.replaceInput.value;
        const content = this.textarea.getContent();
        const nextContent = this.matches.reduceRight((result, match) =>
            result.slice(0, match.start) + replacement + result.slice(match.end), content
        );
        this.textarea.executeAndAddUndoStack('setContent', nextContent);
        this.findInput.focus();
        this.update();
    }

    handleInputKeydown(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            event.shiftKey ? this.findPrevious() : this.findNext();
        }
    }

    handleKeydown(event) {
        const modifier = event.ctrlKey || event.metaKey;
        if (modifier && event.key.toLowerCase() === 'f') {
            event.preventDefault();
            event.stopImmediatePropagation();
            this.open(false);
        } else if (modifier && event.key.toLowerCase() === 'h') {
            event.preventDefault();
            event.stopImmediatePropagation();
            this.open(true);
        } else if (event.key === 'Escape' && this.panel && !this.panel.hidden) {
            event.preventDefault();
            this.close();
        }
    }
}
