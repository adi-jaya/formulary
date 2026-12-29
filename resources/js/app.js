import './bootstrap';
import Alpine from 'alpinejs';

const syncCsrfToken = (token) => {
    if (!token || typeof token !== 'string') return;
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) {
        meta.setAttribute('content', token);
    }
    document.querySelectorAll('input[name="_token"]').forEach((el) => {
        el.value = token;
    });
};

Alpine.data('proposalForm', () => {
    let initialData = {
        initialItems: [],
        initialNotes: '',
        hasOldInput: false,
        hasFlashSuccess: false,
        keepAliveUrl: '/auth/keep-alive',
        gateUrl: '/gate',
    };
    const dataElement = document.getElementById('proposal-form-data');
    if (dataElement && dataElement.textContent) {
        try {
            initialData = Object.assign(initialData, JSON.parse(dataElement.textContent));
        } catch (e) {
            console.error('Failed to parse proposal initial data', e);
        }
    }

    const emptyItem = () => ({
        medicine_name: '',
        sik2_medicine_code: '',
        active_ingredient: '',
        principal_name: '',
        clinical_justification: '',
        autoFilledPrincipal: false,
        autoFilledIngredient: false,
    });

    const initialItems = initialData.initialItems && initialData.initialItems.length
        ? initialData.initialItems.map((it) => ({
            medicine_name: it.medicine_name || '',
            sik2_medicine_code: it.sik2_medicine_code || '',
            active_ingredient: it.active_ingredient || '',
            principal_name: it.principal_name || '',
            clinical_justification: it.clinical_justification || '',
            autoFilledPrincipal: false,
            autoFilledIngredient: false,
        }))
        : [emptyItem()];

    return {
        items: initialItems,
        notes: initialData.initialNotes || '',
        submitting: false,
        showCommitModal: false,
        duplicateError: '',
        duplicateKeys: {},
        draftSaveError: '',
        isKeyboardVisible: false,

        // Draft Management State
        storageKey: initialData.draftKey || 'formulary_draft_v2',
        isDraftRestored: false,
        autoSaveTimer: null,

        // Session & CSRF Resilience State
        sessionExpired: false,
        submitError: '',
        allowUnload: false,
        keepAliveUrl: initialData.keepAliveUrl || '/auth/keep-alive',
        gateUrl: initialData.gateUrl || '/gate',
        keepAliveTimer: null,
        lastKeepAliveAt: Date.now(),

        init() {
            if (initialData.hasFlashSuccess) {
                try {
                    localStorage.removeItem(this.storageKey);
                } catch (e) {
                    console.warn('LocalStorage access error on purge', e);
                }
            } else if (!initialData.hasOldInput) {
                try {
                    const rawDraft = localStorage.getItem(this.storageKey);
                    if (rawDraft) {
                        const parsed = JSON.parse(rawDraft);
                        const hasNotes = typeof parsed.notes === 'string' && parsed.notes.trim() !== '';
                        const hasItems = Array.isArray(parsed.items) && parsed.items.some(
                            (it) => typeof it.medicine_name === 'string' && it.medicine_name.trim() !== ''
                        );

                        if (hasNotes || hasItems) {
                            this.notes = parsed.notes || '';
                            if (Array.isArray(parsed.items) && parsed.items.length > 0) {
                                this.items = parsed.items.map((it) => ({
                                    medicine_name: it.medicine_name || '',
                                    sik2_medicine_code: it.sik2_medicine_code || '',
                                    active_ingredient: it.active_ingredient || '',
                                    principal_name: it.principal_name || '',
                                    clinical_justification: it.clinical_justification || '',
                                    autoFilledPrincipal: Boolean(it.autoFilledPrincipal),
                                    autoFilledIngredient: Boolean(it.autoFilledIngredient),
                                }));
                            }
                            this.isDraftRestored = true;
                        }
                    }
                } catch (e) {
                    console.warn('Failed to restore draft from localStorage', e);
                }
            }

            this.rebuildDuplicateKeys();

            this.$watch('notes', () => this.scheduleAutoSave());
            this.$watch('items', () => {
                this.duplicateError = '';
                this.rebuildDuplicateKeys();
                this.scheduleAutoSave();
            }, { deep: true });

            window.addEventListener('beforeunload', (e) => {
                if (this.submitting || this.allowUnload) return;
                if (this.hasUnsavedChanges()) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });

            document.addEventListener('visibilitychange', () => {
                if (
                    document.visibilityState === 'visible' &&
                    !this.sessionExpired &&
                    !this.submitting &&
                    Date.now() - this.lastKeepAliveAt > 60_000
                ) {
                    this.syncSessionToken({ silentNetworkError: true });
                }
            });

            window.addEventListener('pageshow', (event) => {
                if (event.persisted && !this.sessionExpired) {
                    this.syncSessionToken({ silentNetworkError: true });
                }
            });

            window.addEventListener('formulary:session-expired', () => {
                this.handleSessionExpired();
            });

            this.keepAliveTimer = setInterval(() => {
                if (document.visibilityState === 'visible' && !this.sessionExpired && !this.submitting) {
                    this.syncSessionToken({ silentNetworkError: true });
                }
            }, 10 * 60 * 1000);

            if (window.visualViewport) {
                let baseHeight = window.visualViewport.height;
                const checkKeyboard = () => {
                    this.isKeyboardVisible = window.visualViewport.height < baseHeight - 120;
                };

                window.visualViewport.addEventListener('resize', checkKeyboard);
                window.addEventListener('orientationchange', () => {
                    setTimeout(() => {
                        baseHeight = window.visualViewport.height;
                        checkKeyboard();
                    }, 150);
                });
            }
        },

        normalizeMedicineKey(name) {
            return (name || '').trim().replace(/\s+/g, ' ').toLowerCase();
        },

        rebuildDuplicateKeys() {
            const counts = Object.create(null);
            for (const it of this.items) {
                const key = this.normalizeMedicineKey(it?.medicine_name);
                if (!key) continue;
                counts[key] = (counts[key] || 0) + 1;
            }

            const nextDupes = {};
            for (const key in counts) {
                if (counts[key] >= 2) {
                    nextDupes[key] = true;
                }
            }

            const prevKeys = Object.keys(this.duplicateKeys);
            const nextKeys = Object.keys(nextDupes);
            if (prevKeys.length !== nextKeys.length || nextKeys.some((k) => !this.duplicateKeys[k])) {
                this.duplicateKeys = nextDupes;
            }
        },

        isDuplicate(index) {
            const key = this.normalizeMedicineKey(this.items[index]?.medicine_name);
            return Boolean(key && this.duplicateKeys[key]);
        },

        hasDuplicates() {
            this.rebuildDuplicateKeys();
            return Object.keys(this.duplicateKeys).length > 0;
        },

        isFormEmpty() {
            const noNotes = !this.notes || this.notes.trim() === '';
            const noItems = !this.items || this.items.length === 0 || this.items.every(
                (it) => (!it.medicine_name || it.medicine_name.trim() === '') &&
                        (!it.active_ingredient || it.active_ingredient.trim() === '') &&
                        (!it.principal_name || it.principal_name.trim() === '') &&
                        (!it.clinical_justification || it.clinical_justification.trim() === '')
            );
            return noNotes && noItems;
        },

        scheduleAutoSave() {
            clearTimeout(this.autoSaveTimer);
            this.autoSaveTimer = setTimeout(() => {
                this.saveDraft();
            }, 500);
        },

        saveDraft() {
            if (this.submitting) return;

            try {
                if (this.isFormEmpty()) {
                    localStorage.removeItem(this.storageKey);
                    this.draftSaveError = '';
                    return;
                }

                const payload = {
                    items: this.items,
                    notes: this.notes,
                    savedAt: Date.now(),
                };
                localStorage.setItem(this.storageKey, JSON.stringify(payload));
                this.draftSaveError = '';
            } catch (e) {
                console.warn('Failed to save draft to localStorage', e);
                try {
                    localStorage.removeItem(this.storageKey);
                } catch (_) {
                    // ignore secondary storage errors
                }
                this.isDraftRestored = false;
                this.draftSaveError = 'Penyimpanan draf otomatis di browser penuh atau tidak tersedia. Draf lama dihapus agar tidak keliru; mohon jangan menutup halaman ini sebelum menekan Kirim Usulan.';
            }
        },

        clearDraft() {
            try {
                localStorage.removeItem(this.storageKey);
            } catch (e) {
                console.warn('Failed to clear draft from localStorage', e);
            }

            this.notes = '';
            this.items = [emptyItem()];
            this.isDraftRestored = false;
            this.draftSaveError = '';
            this.duplicateError = '';
            this.rebuildDuplicateKeys();
        },

        hasUnsavedChanges() {
            if (this.submitting) return false;
            const hasNotes = Boolean(this.notes && this.notes.trim() !== '');
            const hasItems = Array.isArray(this.items) && this.items.some(
                (it) => Boolean(
                    it.medicine_name?.trim() ||
                    it.active_ingredient?.trim() ||
                    it.principal_name?.trim() ||
                    it.clinical_justification?.trim()
                )
            );
            return hasNotes || hasItems;
        },

        openCommitModal() {
            if (this.submitting) return;
            const form = document.getElementById('proposal-form');
            if (!form) return;

            if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
                return;
            }

            if (this.hasDuplicates()) {
                this.duplicateError = 'Terdapat nama obat yang sama pada lebih dari satu baris. Mohon perbaiki sebelum mengirim usulan.';
                return;
            }

            this.duplicateError = '';
            this.showCommitModal = true;
        },

        handleSessionExpired() {
            clearTimeout(this.autoSaveTimer);
            this.saveDraft();
            this.sessionExpired = true;
            this.showCommitModal = false;
            this.submitting = false;
            if (this.keepAliveTimer) {
                clearInterval(this.keepAliveTimer);
                this.keepAliveTimer = null;
            }
        },

        async syncSessionToken({ silentNetworkError = true } = {}) {
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 8000);

            try {
                const res = await fetch(this.keepAliveUrl, {
                    method: 'GET',
                    headers: {
                        Accept: 'application/json',
                    },
                    cache: 'no-store',
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                if (res.status === 401) {
                    this.handleSessionExpired();
                    return 'expired';
                }

                if (!res.ok) {
                    return silentNetworkError ? 'error' : 'network_error';
                }

                const data = await res.json().catch(() => null);
                if (data && typeof data.csrf_token === 'string' && data.csrf_token !== '') {
                    syncCsrfToken(data.csrf_token);
                }

                this.sessionExpired = false;
                this.lastKeepAliveAt = Date.now();
                return 'ok';
            } catch (_) {
                return silentNetworkError ? 'error' : 'network_error';
            } finally {
                clearTimeout(timeoutId);
            }
        },

        goToRelogin() {
            clearTimeout(this.autoSaveTimer);
            this.saveDraft();
            this.allowUnload = true;
            window.location.href = this.gateUrl;
        },

        async confirmSubmit() {
            if (this.submitting) return;
            const form = document.getElementById('proposal-form');
            if (!form) return;

            if (this.$refs.itemsJson) {
                const payloadItems = this.items.map(({
                    medicine_name,
                    sik2_medicine_code,
                    active_ingredient,
                    principal_name,
                    clinical_justification,
                }) => ({
                    medicine_name,
                    sik2_medicine_code,
                    active_ingredient,
                    principal_name,
                    clinical_justification,
                }));
                this.$refs.itemsJson.value = JSON.stringify(payloadItems);
            }

            clearTimeout(this.autoSaveTimer);
            this.saveDraft();

            this.showCommitModal = false;
            this.submitting = true;
            this.submitError = '';

            const status = await this.syncSessionToken({ silentNetworkError: false });
            if (status === 'expired') {
                this.submitting = false;
                return;
            }
            if (status !== 'ok') {
                this.submitting = false;
                this.submitError = 'Koneksi internet sedang terganggu. Draf Anda aman tersimpan di perangkat ini — silakan coba kirim kembali saat sinyal stabil.';
                return;
            }

            form.submit();
        },

        addItem() {
            this.items.push(emptyItem());
            this.$nextTick(() => {
                const inputs = document.querySelectorAll('[data-medicine-input]');
                if (inputs.length > 0) {
                    inputs[inputs.length - 1].focus();
                }
            });
        },

        removeItem(index) {
            if (this.items.length > 1) {
                this.items.splice(index, 1);
            }
        },
    };
});

Alpine.data('medicineAutocomplete', (item) => ({
    isOpen: false,
    suggestions: [],
    highlightedIndex: -1,
    debounceTimer: null,
    abortController: null,

    handleInput(e) {
        clearTimeout(this.debounceTimer);
        if (this.abortController) {
            this.abortController.abort();
            this.abortController = null;
        }

        // Reset SIMRS code when user manually edits medicine name
        if ('sik2_medicine_code' in item) {
            item.sik2_medicine_code = '';
        }

        const val = e.target.value.trim();
        this.highlightedIndex = -1;
        if (val.length < 1) {
            this.suggestions = [];
            this.isOpen = false;
            return;
        }

        this.debounceTimer = setTimeout(() => {
            if ((item.medicine_name || '').trim().length < 1) {
                this.suggestions = [];
                this.isOpen = false;
                return;
            }

            this.abortController = new AbortController();
            fetch(`/api/suggestions/medicines?q=${encodeURIComponent(val)}`, {
                signal: this.abortController.signal,
            })
                .then((res) => {
                    if (res.status === 401) {
                        window.dispatchEvent(new CustomEvent('formulary:session-expired'));
                        this.suggestions = [];
                        this.isOpen = false;
                        return null;
                    }
                    return res.json();
                })
                .then((json) => {
                    if (!json) return;
                    if ((item.medicine_name || '').trim().length < 1) {
                        this.suggestions = [];
                        this.isOpen = false;
                        return;
                    }
                    this.suggestions = json.data || [];
                    this.isOpen = this.suggestions.length > 0;
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') return;
                    this.suggestions = [];
                    this.isOpen = false;
                });
        }, 180);
    },

    navigateDown() {
        if (!this.isOpen) return;
        if (this.highlightedIndex < this.suggestions.length - 1) {
            this.highlightedIndex++;
        }
    },

    navigateUp() {
        if (!this.isOpen) return;
        if (this.highlightedIndex > 0) {
            this.highlightedIndex--;
        }
    },

    selectHighlighted() {
        if (this.highlightedIndex >= 0 && this.suggestions[this.highlightedIndex]) {
            this.pick(this.suggestions[this.highlightedIndex]);
        }
    },

    pick(sug) {
        clearTimeout(this.debounceTimer);
        if (this.abortController) {
            this.abortController.abort();
            this.abortController = null;
        }
        item.medicine_name = sug.medicine_name;
        if ('sik2_medicine_code' in item) {
            item.sik2_medicine_code = sug.sik2_medicine_code || '';
        }
        if ('active_ingredient' in item && sug.active_ingredient && (!item.active_ingredient || item.autoFilledIngredient)) {
            item.active_ingredient = sug.active_ingredient;
            item.autoFilledIngredient = true;
        }
        if (sug.principal_name && (!item.principal_name || item.autoFilledPrincipal)) {
            item.principal_name = sug.principal_name;
            item.autoFilledPrincipal = true;
        }
        this.suggestions = [];
        this.isOpen = false;
    },
}));

Alpine.data('principalAutocomplete', (item) => ({
    isOpen: false,
    suggestions: [],
    highlightedIndex: -1,
    debounceTimer: null,
    abortController: null,

    handleInput(e) {
        clearTimeout(this.debounceTimer);
        if (this.abortController) {
            this.abortController.abort();
            this.abortController = null;
        }

        item.autoFilledPrincipal = false;
        const val = e.target.value.trim();
        this.highlightedIndex = -1;
        if (val.length < 1) {
            this.suggestions = [];
            this.isOpen = false;
            return;
        }

        this.debounceTimer = setTimeout(() => {
            if ((item.principal_name || '').trim().length < 1) {
                this.suggestions = [];
                this.isOpen = false;
                return;
            }

            this.abortController = new AbortController();
            fetch(`/api/suggestions/principals?q=${encodeURIComponent(val)}`, {
                signal: this.abortController.signal,
            })
                .then((res) => {
                    if (res.status === 401) {
                        window.dispatchEvent(new CustomEvent('formulary:session-expired'));
                        this.suggestions = [];
                        this.isOpen = false;
                        return null;
                    }
                    return res.json();
                })
                .then((json) => {
                    if (!json) return;
                    if ((item.principal_name || '').trim().length < 1) {
                        this.suggestions = [];
                        this.isOpen = false;
                        return;
                    }
                    this.suggestions = json.data || [];
                    this.isOpen = this.suggestions.length > 0;
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') return;
                    this.suggestions = [];
                    this.isOpen = false;
                });
        }, 180);
    },

    navigateDown() {
        if (!this.isOpen) return;
        if (this.highlightedIndex < this.suggestions.length - 1) {
            this.highlightedIndex++;
        }
    },

    navigateUp() {
        if (!this.isOpen) return;
        if (this.highlightedIndex > 0) {
            this.highlightedIndex--;
        }
    },

    selectHighlighted() {
        if (this.highlightedIndex >= 0 && this.suggestions[this.highlightedIndex]) {
            this.pick(this.suggestions[this.highlightedIndex]);
        }
    },

    pick(name) {
        clearTimeout(this.debounceTimer);
        if (this.abortController) {
            this.abortController.abort();
            this.abortController = null;
        }
        item.principal_name = name;
        item.autoFilledPrincipal = false;
        this.suggestions = [];
        this.isOpen = false;
    },
}));

Alpine.data('customSelect', (config) => ({
    isOpen: false,
    value: config.value || '',
    options: config.options || [],
    search: '',
    highlightedIndex: -1,

    init() {
        this.$watch('isOpen', (val) => {
            if (val) {
                this.search = '';
                this.highlightedIndex = -1;
                this.$nextTick(() => {
                    if (this.$refs.searchInput) {
                        this.$refs.searchInput.focus();
                    }
                });
            }
        });
    },

    get filteredOptions() {
        const q = this.search.trim().toLowerCase();
        if (!q) return this.options;
        return this.options.filter((opt) => {
            const label = typeof opt === 'string' ? opt : (opt.label || opt.value || '');
            return label.toLowerCase().includes(q);
        });
    },

    get selectedLabel() {
        if (!this.value) return config.placeholder || 'Pilih...';
        const found = this.options.find((opt) => {
            const val = typeof opt === 'string' ? opt : opt.value;
            return val === this.value;
        });
        if (!found) return this.value;
        return typeof found === 'string' ? found : found.label;
    },

    select(val) {
        this.value = val;
        this.isOpen = false;
        this.search = '';
        this.highlightedIndex = -1;
    },

    clear() {
        this.value = '';
        this.isOpen = false;
        this.search = '';
        this.highlightedIndex = -1;
    },

    navigateDown() {
        const list = this.filteredOptions;
        if (this.highlightedIndex < list.length - 1) {
            this.highlightedIndex++;
            this.scrollToHighlighted();
        }
    },

    navigateUp() {
        if (this.highlightedIndex > 0) {
            this.highlightedIndex--;
            this.scrollToHighlighted();
        }
    },

    selectHighlighted() {
        const list = this.filteredOptions;
        if (this.highlightedIndex >= 0 && list[this.highlightedIndex]) {
            const item = list[this.highlightedIndex];
            this.select(typeof item === 'string' ? item : item.value);
        }
    },

    scrollToHighlighted() {
        this.$nextTick(() => {
            const listEl = this.$refs.optionsList;
            if (!listEl) return;
            const highlightedEl = listEl.querySelector(`[data-index="${this.highlightedIndex}"]`);
            if (highlightedEl) {
                highlightedEl.scrollIntoView({ block: 'nearest' });
            }
        });
    },
}));

Alpine.data('actionMenu', () => ({
    open: false,
    positioned: false,
    menuId: '',
    top: 0,
    left: 0,
    _onScroll: null,
    _onResize: null,
    _onCloseOthers: null,

    init() {
        this.menuId = 'am-' + Math.random().toString(36).slice(2, 9);
        this._onScroll = () => {
            if (this.open) this.close();
        };
        this._onResize = () => {
            if (this.open) this.close();
        };
        this._onCloseOthers = (e) => {
            if (e.detail !== this.menuId && this.open) {
                this.close();
            }
        };

        window.addEventListener('scroll', this._onScroll, true);
        window.addEventListener('resize', this._onResize);
        window.addEventListener('formulary:close-action-menus', this._onCloseOthers);
    },

    destroy() {
        window.removeEventListener('scroll', this._onScroll, true);
        window.removeEventListener('resize', this._onResize);
        window.removeEventListener('formulary:close-action-menus', this._onCloseOthers);
    },

    toggle() {
        if (this.open) {
            this.close();
            return;
        }
        window.dispatchEvent(new CustomEvent('formulary:close-action-menus', { detail: this.menuId }));
        window.dispatchEvent(new CustomEvent('formulary:close-metric-popovers', { detail: null }));
        this.positioned = false;
        this.open = true;
        this.$nextTick(() => this.updatePosition());
    },

    close() {
        this.open = false;
        this.positioned = false;
    },

    updatePosition() {
        if (!this.$refs.trigger || !this.$refs.panel) return;
        const rect = this.$refs.trigger.getBoundingClientRect();
        const panelRect = this.$refs.panel.getBoundingClientRect();
        const panelW = panelRect.width || 208;
        const panelH = panelRect.height || 160;

        const left = Math.max(12, Math.min(rect.right - panelW, window.innerWidth - panelW - 12));
        let top = rect.bottom + 6;
        if (top + panelH + 12 > window.innerHeight && rect.top - panelH - 6 >= 12) {
            top = rect.top - panelH - 6;
        }

        this.top = Math.round(top);
        this.left = Math.round(left);
        this.positioned = true;
    },
}));

Alpine.data('metricPopover', () => ({
    open: false,
    hoverOpen: false,
    positioned: false,
    popoverId: '',
    top: 0,
    left: 0,
    _onScroll: null,
    _onResize: null,
    _onCloseOthers: null,

    get isVisible() {
        return this.open || this.hoverOpen;
    },

    init() {
        this.popoverId = 'mp-' + Math.random().toString(36).slice(2, 9);
        this._onScroll = () => {
            if (this.isVisible) this.close();
        };
        this._onResize = () => {
            if (this.isVisible) this.close();
        };
        this._onCloseOthers = (e) => {
            if (e.detail !== this.popoverId && this.isVisible) {
                this.close();
            }
        };

        window.addEventListener('scroll', this._onScroll, true);
        window.addEventListener('resize', this._onResize);
        window.addEventListener('formulary:close-metric-popovers', this._onCloseOthers);
    },

    destroy() {
        window.removeEventListener('scroll', this._onScroll, true);
        window.removeEventListener('resize', this._onResize);
        window.removeEventListener('formulary:close-metric-popovers', this._onCloseOthers);
    },

    openHover() {
        if (window.matchMedia && !window.matchMedia('(hover: hover)').matches) return;
        if (this.open) return;
        this.positioned = false;
        this.hoverOpen = true;
        this.$nextTick(() => this.updatePosition());
    },

    closeHover() {
        this.hoverOpen = false;
        if (!this.open) {
            this.positioned = false;
        }
    },

    toggleTap() {
        if (this.open) {
            this.close();
            return;
        }
        window.dispatchEvent(new CustomEvent('formulary:close-metric-popovers', { detail: this.popoverId }));
        window.dispatchEvent(new CustomEvent('formulary:close-action-menus', { detail: null }));
        this.hoverOpen = false;
        this.positioned = false;
        this.open = true;
        this.$nextTick(() => this.updatePosition());
    },

    close() {
        this.open = false;
        this.hoverOpen = false;
        this.positioned = false;
    },

    updatePosition() {
        if (!this.$refs.trigger || !this.$refs.panel) return;
        const rect = this.$refs.trigger.getBoundingClientRect();
        const panelRect = this.$refs.panel.getBoundingClientRect();
        const panelW = panelRect.width || 240;
        const panelH = panelRect.height || 80;

        const centeredLeft = rect.left + (rect.width / 2) - (panelW / 2);
        const left = Math.max(12, Math.min(centeredLeft, window.innerWidth - panelW - 12));
        let top = rect.bottom + 8;
        if (top + panelH + 12 > window.innerHeight && rect.top - panelH - 8 >= 12) {
            top = rect.top - panelH - 8;
        }

        this.top = Math.round(top);
        this.left = Math.round(left);
        this.positioned = true;
    },
}));

Alpine.data('navScrollFade', () => ({
    canScrollLeft: false,
    canScrollRight: false,
    _onResize: null,

    init() {
        this._onResize = () => this.update();
        window.addEventListener('resize', this._onResize);

        this.$nextTick(() => {
            const scroller = this.$refs.scroller;
            if (scroller) {
                const active = scroller.querySelector('[aria-current="page"]');
                if (active && scroller.scrollWidth > scroller.clientWidth) {
                    const navRect = scroller.getBoundingClientRect();
                    const activeRect = active.getBoundingClientRect();
                    scroller.scrollLeft += (activeRect.left - navRect.left) - (scroller.clientWidth - activeRect.width) / 2;
                }
            }
            this.update();
        });
    },

    destroy() {
        window.removeEventListener('resize', this._onResize);
    },

    update() {
        const el = this.$refs.scroller;
        if (!el) return;
        this.canScrollLeft = el.scrollLeft > 4;
        this.canScrollRight = el.scrollLeft + el.clientWidth < el.scrollWidth - 4;
    },

    scrollByAmount(delta) {
        this.$refs.scroller?.scrollBy({ left: delta, behavior: 'smooth' });
    },
}));

window.Alpine = Alpine;

Alpine.start();
