document.addEventListener('DOMContentLoaded', function () {
    /**
     * Apply a function to an array of DOM elements selected by a selector.
     * @param {string} selector - The CSS selector.
     * @param {function} func - The function to apply to selected elements.
     * @param {HTMLElement} parent - The parent element to search within (default is document).
     */
    function applyFunctionToSelector(selector, func, parent = document) {
        if (!parent) {
            parent = document;
        }
        const selectedElements = parent.querySelectorAll(selector);
        Array.from(selectedElements).forEach(func);
    }

    /**
     * Shortcut for document.querySelector.
     * @param {string} selector - The CSS selector.
     * @param {HTMLElement} parent - The parent element to search within (default is document).
     * @returns {HTMLElement|null} - The first matching element or null if not found.
     */
    function querySelector(selector, parent = document) {
        if (!parent) {
            parent = document;
        }
        return parent.querySelector(selector);
    }

    /**
     * Compare two version numbers.
     * @param {string} serverVersion - The server version number.
     * @param {string} currentVersion - The current version number.
     * @returns {number} - 1 if server version is greater, -1 if current version is greater, 0 if equal.
     */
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

    const xConfig = querySelector('.x-config');
    const xContent = querySelector('.x-content', xConfig);

    // Move the form element
    const form = xConfig.parentNode.querySelector(':scope > form');
    form.parentNode.removeChild(form);
    xContent.appendChild(form);

    // Restore the active state
    const xTabs = querySelector('.x-tabs', xConfig);
    let active = sessionStorage.getItem('x-active') || '.x-notice';

    applyFunctionToSelector(active, el => {
        el.classList.add('active');
    }, xContent);

    applyFunctionToSelector(`[data-class="${active.replace('.', '')}"]`, el => {
        el.classList.add('active');
    }, xTabs);

    // Handle tab clicks
    Array.from(xTabs.querySelectorAll(':scope > li')).forEach(el => {
        el.addEventListener('click', event => {
            event.preventDefault();
            event.stopPropagation();
            window.scrollTo(0, 0);

            applyFunctionToSelector('.x-tabs li', el => {
                el.classList.remove('active');
            });

            event.target.classList.add('active');
            const className = '.' + event.target.dataset.class;
            sessionStorage.setItem('x-active', className);

            applyFunctionToSelector('.x-item', el => {
                el.classList.remove('active');
            }, xContent);

            applyFunctionToSelector(className, el => {
                el.classList.add('active');
            }, xContent);
        });
    });

    function parseVersion(text) {
        const match = String(text || '').match(/\d+(?:\.\d+){1,3}/);
        return match ? match[0] : '';
    }

    function renderReleaseHtml(release) {
        const changelog = release && typeof release.changelog === 'string' ? release.changelog.trim() : '';
        if (!changelog) {
            return '';
        }
        if (release.changelog_format === 'html') {
            return changelog;
        }
        if (window.HyperDown) {
            try {
                return new window.HyperDown().makeHtml(changelog);
            } catch (e) {
            }
        }
        return changelog;
    }

    // Load the log
    if (typeof window.XEditorUpdateURL === 'string' && window.XEditorUpdateURL.startsWith('http')) {
        fetch(window.XEditorUpdateURL)
            .then(response => response.json())
            .then(payload => {
                const releases = payload && Array.isArray(payload.data) ? payload.data : [];
                const latest = releases[0];
                if (!latest) {
                    return;
                }
                const serverVersion = parseVersion(latest.version || '');
                if (!serverVersion) {
                    return;
                }
                const xNotice = querySelector('.x-notice', xConfig);
                const title = querySelector('.title', xConfig);
                if (!xNotice || !title) {
                    return;
                }

                const loadingNode = querySelector('.loading', title);
                if (loadingNode) {
                    loadingNode.remove();
                }

                const versionNode = querySelector('.latest.version', title);
                if (versionNode) {
                    versionNode.textContent = serverVersion;
                    versionNode.classList.add('active');
                }

                const messageNode = querySelector('.message', xNotice);
                if (messageNode) {
                    const container = document.createElement('div');
                    releases.forEach(release => {
                        if (!release || !release.version) {
                            return;
                        }
                        const heading = document.createElement('h2');
                        heading.textContent = release.version;
                        container.appendChild(heading);
                        const body = document.createElement('div');
                        const html = renderReleaseHtml(release);
                        if (window.DOMPurify && typeof window.DOMPurify.sanitize === 'function') {
                            body.innerHTML = window.DOMPurify.sanitize(html, {
                                USE_PROFILES: {html: true},
                            });
                        } else {
                            body.textContent = release.changelog || '';
                        }
                        container.appendChild(body);
                    });
                    messageNode.replaceChildren(...Array.from(container.childNodes));
                }

                if (serverVersion && compareVersions(serverVersion, title.dataset.version || '') > 0) {
                    querySelector('.latest.found', title)?.classList.add('active');
                } else {
                    querySelector('.latest', title)?.classList.add('active');
                }
            })
            .catch(err => console.log('Request Failed', err));
    }

    if (location.hash) {
        // 跳转到相应 Tab
        let hashNode = document.querySelector(location.hash);
        if (hashNode && hashNode.classList.contains('x-item')) {
            document.querySelectorAll('.x-item.active').forEach(i => i.classList.remove('active'));
            let classList = JSON.parse(JSON.stringify([...hashNode.classList]));
            classList = classList.filter(c => c.startsWith('x-') && c !== "x-item");
            document.querySelector(`[data-class="${classList[0]}"]`).click();
        }
    }
});
