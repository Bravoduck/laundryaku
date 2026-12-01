<div class="wa-message-menu" x-ref="messageMenu" x-show="messageMenu" x-cloak
    :style="{ left: menuX + 'px', top: menuY + 'px' }" x-transition.opacity.duration.100ms
    x-on:click.outside="closeMessageMenu()" x-on:keydown.escape.stop="closeMessageMenu(true)"
    x-on:keydown="menuKey($event)" role="menu" aria-label="Tindakan pesan">
    @if ($canInteract)<div class="wa-reaction-picker" aria-label="Reaksi cepat">
        <template x-for="emoji in reactionEmoji" :key="emoji"><button type="button" :aria-label="'Reaksi ' + emoji" :disabled="menuBusy || !messageMenu?.available" x-on:click="messageAction('reactTo', emoji)" x-text="emoji"></button></template>
        <button type="button" aria-label="Emoji lainnya" x-on:click="showMoreEmoji(true)" :aria-expanded="moreEmoji" :disabled="!messageMenu?.available"><x-heroicon-o-plus /></button>
    </div>
    <div class="wa-extra-emoji" x-show="moreEmoji" x-cloak><template x-for="emoji in extraEmoji" :key="emoji"><button type="button" :aria-label="'Reaksi ' + emoji" :disabled="menuBusy" x-on:click="messageAction('reactTo', emoji)" x-text="emoji"></button></template></div>
    @endif<div class="wa-message-menu-items" x-show="!moreEmoji">
        @if ($canReply)<button type="button" role="menuitem" x-on:click="messageAction('replyTo')" :disabled="menuBusy || !messageMenu?.available"><x-heroicon-o-arrow-uturn-left />Balas</button>@endif
        @if ($canInteract)<button type="button" role="menuitem" x-on:click="showMoreEmoji()" :disabled="menuBusy || !messageMenu?.available"><x-heroicon-o-face-smile />Beri reaksi</button>@endif
        <a role="menuitem" x-show="messageMenu?.download" :href="messageMenu?.download" x-on:click="closeMessageMenu()"><x-heroicon-o-arrow-down-tray />Unduh lampiran</a>
        @if ($canForward)<button type="button" role="menuitem" x-on:click="messageAction('prepareForward')" :disabled="menuBusy || !messageMenu?.available"><x-heroicon-o-arrow-right />Teruskan</button>@endif
        @if ($canInteract)<button type="button" role="menuitem" x-on:click="messageAction('pinMessage')" :disabled="menuBusy || !messageMenu?.available"><x-heroicon-o-bookmark /><span x-text="messageMenu?.pinned ? 'Lepas sematan' : 'Sematkan pesan'"></span></button>@endif
        @if ($canDelete)<button type="button" class="wa-menu-delete" role="menuitem" x-on:click="messageAction('requestDeleteMessage')" :disabled="menuBusy"><x-heroicon-o-trash />Hapus pesan</button>@endif
    </div>
</div>
