<style id="wa-web-polish">
    .wa { --wa-chat:#efeae2; --wa-bubble:#d9fdd3; --wa-green:#008069; --wa-green-soft:#e7f3ed; }
    .dark .wa { --wa-chat:#0b141a; --wa-bubble:#005c4b; --wa-green:#54d2a5; --wa-green-soft:#1c3633; }
    .wa-new-button { width:40px; height:40px; border:0; border-radius:50%; color:#fff; background:#00a884; }
    .wa-new-button:hover { background:#008c70; }
    .wa-new-button svg { width:23px; height:23px; }
    .wa-list-heading { padding:18px 18px 16px; }
    .wa-list-heading h2 { color:var(--wa-green); font-size:21px; letter-spacing:-.4px; }
    .wa-search { border:0; border-radius:24px; padding:0 14px; }
    .wa-filters { display:flex; flex-wrap:wrap; gap:6px; padding:12px 16px; }
    .wa-filter { border:1px solid var(--wa-line); border-radius:20px; padding:6px 10px; font-weight:400; min-height:30px; }
    .wa-filter.is-active { border-color:transparent; }
    .wa-conversation { border:0; padding:14px 16px; align-items:center; }
    .wa-conversation:not(:last-child) .wa-conversation-content { border-bottom:1px solid var(--wa-line); padding-bottom:12px; margin-bottom:-12px; }
    .wa-conversation.is-selected { background:var(--wa-soft); }
    .wa-conversation.is-selected::before { display:none; }
    .wa-list .wa-avatar { width:46px; height:46px; }
    .wa-transcript { padding:20px clamp(18px,5%,64px); background-color:var(--wa-chat);
        background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='220' height='220' viewBox='0 0 220 220'%3E%3Cg fill='none' stroke='%2397836a' stroke-opacity='.11' stroke-width='1.15' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m24 16 8-4 7 5 7-5 8 4-4 13-6-3v24H34V26l-6 3zM106 20c-13-18-29 1 0 21 29-20 13-39 0-21zM167 14l4 9 10 1-7 7 2 10-9-5-9 5 2-10-7-7 10-1zM16 94h38l-4 27H20zM22 94l9-14m16 14L38 80m-10 21v12m12-12v12M96 92c12-16 24 10 12 17-12 7-24-12-12-17zM88 114l24 10m-22 5 17 7M163 83h30v22h-30zM164 110h28m-23-29 7-10 9 10M27 164c-16 0-18 20 0 20h11c14 0 14-20 0-20zM30 184l-5 9m11-9 5 9M87 165l17-8 17 8v22l-17 8-17-8zM87 165l17 9 17-9m-17 9v21M164 164c3-9 11-9 15 0s12 9 15 0m-30 14c3-9 11-9 15 0s12 9 15 0M66 55l2 4m-5-1 8-2M141 60l2 4m-5-1 8-2M64 147l2 4m-5-1 8-2M141 145l2 4m-5-1 8-2'/%3E%3C/g%3E%3C/svg%3E"); }
    .dark .wa-transcript { background-blend-mode:screen; }
    .wa-message-row { margin-bottom:8px; padding:0 6px; }
    .wa-bubble { position:relative; padding:7px 10px 5px; border:0; border-radius:8px; box-shadow:0 1px 1px #00000018; max-width:min(85%,650px); }
    .is-outbound .wa-bubble { border-radius:8px; }
    .wa-bubble::before { content:''; position:absolute; top:0; left:-7px; width:9px; height:12px; background:var(--wa-bg); clip-path:polygon(0 0,100% 0,100% 100%); }
    .is-outbound .wa-bubble::before { left:auto; right:-7px; background:var(--wa-bubble); clip-path:polygon(0 0,100% 0,0 100%); }
    .wa-bubble p { line-height:1.5; }
    .wa-message-author { font-size:10px; color:var(--wa-muted); font-weight:500; padding-right:0; margin:5px 0 0; line-height:1.4; }
    .wa-message-author>span { font-weight:400; }
    .wa-message-meta { gap:5px; margin-top:1px; line-height:1.2; }
    .wa-delivery { color:#667781; align-items:center; }
    .wa-delivery svg { width:24px; height:17px; overflow:visible; }
    .wa-delivery.is-read { color:#53bdeb; }
    .dark .wa-delivery { color:#bac7ce; }
    .dark .wa-delivery.is-read { color:#53bdeb; }
    .wa-bubble.is-sticker-bubble { background:transparent; border:0; box-shadow:none; padding:0; min-width:150px; }
    .wa-bubble.is-sticker-bubble::before { display:none; }
    .wa-message-image.is-sticker { width:180px; height:180px; object-fit:contain; border-radius:0; }
    .is-sticker-bubble .wa-message-meta { width:max-content; margin:5px 0 0 auto; padding:4px 7px; border-radius:8px; background:var(--wa-bg); box-shadow:0 1px 1px #0000000c; }
    .is-sticker-bubble .wa-message-author { width:max-content; max-width:200px; margin-left:auto; padding:2px 6px; border-radius:6px; background:var(--wa-bg); }
    .is-sticker-bubble .wa-message-menu-button { background:var(--wa-bg); }
    .wa-audio { width:320px; gap:10px; flex-wrap:nowrap; padding:5px 0 2px; }
    .wa-audio-label { display:none; }
    .wa-voice-avatar { width:48px; height:48px; border-radius:50%; background:#ded7ff; color:#7354d2; display:flex; justify-content:center; align-items:center; position:relative; flex-shrink:0; }
    .wa-voice-avatar>svg:first-child { width:25px; height:25px; }
    .wa-voice-avatar .wa-voice-mic { position:absolute; width:16px; height:19px; right:-3px; bottom:-1px; color:#00a884; filter:drop-shadow(0 1px 1px #fff); }
    .is-outbound .wa-voice-avatar { order:3; }
    .wa-audio-main { align-self:center; }
    .wa-audio-track { height:26px; }
    .wa-audio-track input { accent-color:#00a884; }
    .wa-waveform span { border-radius:3px; }
    .wa-audio-speed { background:var(--wa-soft); border:0; font-size:10px; padding:3px 5px; }
    .wa-audio .wa-error { white-space:normal; }
    .wa-send-failure { flex-wrap:wrap; gap:8px; }
    .wa-send-failure button { display:inline-flex; align-items:center; gap:5px; padding:5px 8px; border-radius:6px; background:var(--wa-bg); text-decoration:none; }
    .wa-send-failure button svg { width:14px; height:14px; }
    .wa-deletion-audit { display:flex; flex-wrap:wrap; gap:3px 10px; font-size:10px; color:var(--wa-muted); padding-bottom:7px; margin-bottom:7px; border-bottom:1px dashed #b9a586; }
    .wa-deletion-audit small { width:100%; font-size:10px; }
    .wa-bubble.is-audit-deleted { outline:1px dashed #b9a586; }
    .wa-bubble.is-audit-deleted .wa-deleted-message { margin-bottom:5px; font-size:12px; }
    .wa-gif-label { display:inline-block; font-size:10px; font-weight:600; padding:2px 5px; border-radius:4px; background:var(--wa-soft); margin-top:4px; }
    .wa-phone-login { padding:20px 12px; }
    .wa-phone-login h3 { font-size:26px; line-height:1.3; font-weight:500; letter-spacing:-.4px; }
    .wa-phone-login .wa-device-description { margin-top:8px; }
    .wa-phone-fields { width:100%; max-width:340px; margin:26px auto 0; display:flex; flex-direction:column; gap:10px; }
    .wa-country { display:flex; align-items:center; gap:8px; border:1px solid var(--wa-line); border-radius:12px; padding:14px 16px; font-size:14px; }
    .wa-country>span:last-child { margin-left:auto; color:var(--wa-muted); }
    .wa-phone-fields>input { border-radius:12px; padding:14px 16px; }
    .wa-phone-fields>.wa-device-button { align-self:center; border-radius:24px; margin-top:16px; padding-left:24px; padding-right:24px; }
    .wa-phone-code { display:flex; justify-content:center; align-items:center; flex-wrap:wrap; gap:7px; margin:24px 0; padding:22px 12px; border-radius:12px; background:var(--wa-soft); }
    .wa-phone-code kbd { display:inline-flex; align-items:center; justify-content:center; width:40px; height:48px; border:1px solid var(--wa-line); border-radius:8px; background:var(--wa-bg); font-family:inherit; font-size:22px; }
    .wa-code-divider { color:var(--wa-muted); }
    @media(max-width:767px) {
        .wa-new-button { width:44px; height:44px; }
        .wa-transcript { padding:16px 12px; }
        .wa-bubble { max-width:90%; }
        .wa-audio { width:270px; gap:7px; }
        .wa-voice-avatar { width:38px; height:38px; }
        .wa-message-image.is-sticker { width:150px; height:150px; }
        .wa-phone-login { padding:16px 0; }
        .wa-phone-login h3 { font-size:22px; }
        .wa-phone-code { gap:4px; padding:20px 6px; }
        .wa-phone-code kbd { width:29px; height:40px; font-size:18px; }
        .wa-device-footer { flex-wrap:wrap; }
    }
</style>
