{{-- Script helpers shared by the New message page and the reminder editor. --}}
<script>
    window.smsTools = {
        // Same rule as MshastraGateway::segments()
        parts: function (text) {
            var unicode = /[^\x0A\x0D\x20-\x7E£¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉÄÖÑÜ§¿äöñüà€]/.test(text);
            var single = unicode ? 70 : 160, multi = unicode ? 67 : 153;
            return text.length <= single ? 1 : Math.ceil(text.length / multi);
        },

        fill: function (text, values) {
            return text.replace(/\{(\w+)\}/g, function (all, key) {
                return Object.prototype.hasOwnProperty.call(values, key) ? values[key] : all;
            }).replace(/[ \t]+/g, ' ').trim();
        },

        // Put {key} at the cursor, with a space when it would otherwise stick to a word.
        insert: function (box, key) {
            var before = box.value.slice(0, box.selectionStart), after = box.value.slice(box.selectionEnd);
            var tag = (/[\w}.,;:!?]$/.test(before) ? ' ' : '') + '{' + key + '}' + (/^[\w{]/.test(after) ? ' ' : '');
            box.value = before + tag + after;
            box.focus();
            box.selectionStart = box.selectionEnd = before.length + tag.length;
        },
    };
</script>
