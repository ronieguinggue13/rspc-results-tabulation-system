<script>
    window.fitIdCards = () => {
        document.querySelectorAll('[data-id-card]').forEach((card) => {
            const content = card.querySelector('[data-id-card-content]');
            if (!content || !card.clientHeight) return;
            content.style.transform = '';
            const availableHeight = card.clientHeight - parseFloat(getComputedStyle(card).paddingTop) - parseFloat(getComputedStyle(card).paddingBottom);
            const scale = Math.min(1, availableHeight / content.scrollHeight);
            if (scale < 1) content.style.transform = `scale(${scale})`;
        });
    };
    window.addEventListener('load', window.fitIdCards);
    window.addEventListener('beforeprint', window.fitIdCards);
    if (document.fonts) document.fonts.ready.then(window.fitIdCards);
</script>
