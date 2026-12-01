<script data-navigate-once>
    window.waInteractions = () => ({
        messageMenu: null, menuX: 0, menuY: 0, menuBusy: false, moreEmoji: false, menuOrigin: null,
        avatarViewer: null, presenceState: 'unknown', presenceTimer: null, presenceLoading: false,
        messageSearchOpen: false, messageQuery: '', searchResults: [], searchLoading: false, searchFailed: false, searchVersion: 0,
        highlightTimer: null,
        reactionEmoji: ['👍', '❤️', '😂', '😮', '😢', '🙏'],
        extraEmoji: ['😊', '😍', '🥰', '😘', '😁', '🤣', '😅', '😎', '🤔', '🙄', '😴', '😔', '😭', '😡', '🤯', '🥳', '🤗', '🤝', '👏', '🙌', '👌', '✌️', '💪', '✅', '💚', '💛', '💙', '💜', '🔥', '🎉', '✨', '💯'],
        setupInteractions() {
            this.presenceTimer = setInterval(() => this.refreshPresence(), 4000);
            this.$watch('$wire.selectedId', () => {
                this.closeMessageMenu(); this.presenceState = 'unknown'; this.messageSearchOpen = false;
                this.messageQuery = ''; this.searchResults = []; this.searchVersion++;
                this.$nextTick(() => this.refreshPresence());
            });
            this.$nextTick(() => this.refreshPresence());
        },
        cleanupInteractions() { clearInterval(this.presenceTimer); clearTimeout(this.highlightTimer); },
        async refreshPresence() {
            if (this.disposed || !this.$wire.selectedId || document.hidden || this.presenceLoading) return;
            this.presenceLoading = true;
            const id = this.$wire.selectedId;
            try {
                const result = await this.$wire.contactPresence();
                if (this.$wire.selectedId === id && result.id === id) this.presenceState = result.state;
            } catch { if (this.$wire.selectedId === id) this.presenceState = 'unknown'; }
            finally { this.presenceLoading = false; }
        },
        presenceLabel() { return ({ online: 'online', typing: 'sedang mengetik…', recording: 'sedang merekam suara…' })[this.presenceState] || ''; },
        openMessageMenu(event, message) {
            this.menuOrigin = event.currentTarget?.querySelector?.('.wa-message-menu-button') || event.currentTarget;
            const rect = event.currentTarget.getBoundingClientRect();
            this.menuX = event.type === 'contextmenu' ? event.clientX : rect.right - 250;
            this.menuY = event.type === 'contextmenu' ? event.clientY : rect.bottom + 4;
            this.messageMenu = message; this.moreEmoji = false;
            this.repliesOpen = false; this.attachmentsOpen = false;
            this.$nextTick(() => {
                const menu = this.$refs.messageMenu;
                this.adjustMessageMenu();
                menu.querySelector('button')?.focus({ preventScroll: true });
            });
        },
        adjustMessageMenu() {
            const menu = this.$refs.messageMenu;
            this.menuX = Math.max(8, Math.min(this.menuX, window.innerWidth - menu.offsetWidth - 8));
            this.menuY = Math.max(8, Math.min(this.menuY, window.innerHeight - menu.offsetHeight - 8));
        },
        showMoreEmoji(toggle = false) { this.moreEmoji = toggle ? !this.moreEmoji : true; this.$nextTick(() => this.adjustMessageMenu()); },
        closeMessageMenu(restore = false) {
            this.messageMenu = null; this.moreEmoji = false;
            if (restore && this.menuOrigin?.isConnected) this.menuOrigin.focus({ preventScroll: true });
        },
        async messageAction(action, emoji = null) {
            if (!this.messageMenu || this.menuBusy) return;
            const id = this.messageMenu.id;
            this.menuBusy = true;
            try {
                if (action === 'reactTo') await this.$wire.reactTo(id, emoji);
                else await this.$wire[action](id);
                this.closeMessageMenu();
            } catch {
                this.mediaError = 'Tindakan belum dapat diproses. Periksa koneksi lalu coba kembali.';
                this.closeMessageMenu();
            } finally { this.menuBusy = false; }
        },
        toggleMessageSearch() {
            this.messageSearchOpen = !this.messageSearchOpen;
            if (this.messageSearchOpen) { this.detailsOpen = false; this.closeMessageMenu(); this.$nextTick(() => this.$refs.chatSearch?.focus()); }
        },
        async searchChat() {
            const query = this.messageQuery.trim(); const version = ++this.searchVersion; const id = this.$wire.selectedId;
            this.searchFailed = false;
            if (!query) { this.searchResults = []; this.searchLoading = false; return; }
            this.searchLoading = true;
            try {
                const results = await this.$wire.findMessages(query);
                if (version === this.searchVersion && id === this.$wire.selectedId) this.searchResults = results;
            } catch { if (version === this.searchVersion) this.searchFailed = true; }
            finally { if (version === this.searchVersion) this.searchLoading = false; }
        },
        async goToMessage(id) { this.atBottom = false; this.newMessages = false; this.messageSearchOpen = false; await this.$wire.jumpToMessage(id); },
        highlightMessage(id) {
            this.$nextTick(() => {
                const target = this.$el.querySelector('[data-message-id="' + id + '"]');
                if (!target) return;
                this.atBottom = false;
                const log = this.$el.querySelector('[data-transcript]');
                log.scrollTop += target.getBoundingClientRect().top - log.getBoundingClientRect().top - log.clientHeight / 2 + target.offsetHeight / 2;
                this.$el.querySelectorAll('.wa-message-highlight').forEach(el => el.classList.remove('wa-message-highlight'));
                target.classList.add('wa-message-highlight');
                clearTimeout(this.highlightTimer); this.highlightTimer = setTimeout(() => target.classList.remove('wa-message-highlight'), 2400);
            });
        },
        menuKey(event) {
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const buttons = [...this.$refs.messageMenu.querySelectorAll('button, a')].filter(el => !el.disabled && el.offsetParent !== null);
            const index = buttons.indexOf(document.activeElement);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length;
            buttons[next]?.focus();
        }
    });
</script>
