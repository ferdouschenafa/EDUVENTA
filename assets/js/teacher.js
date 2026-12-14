document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-progress-value]').forEach(function (bar) {
        var value = Number(bar.getAttribute('data-progress-value')) || 0;
        bar.style.width = Math.max(0, Math.min(100, value)) + '%';
    });
});
