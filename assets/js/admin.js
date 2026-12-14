document.addEventListener('DOMContentLoaded', function () {
    var search = document.querySelector('[data-table-search]');
    var table = document.querySelector('[data-searchable-table]');
    if (!search || !table) return;

    search.addEventListener('input', function () {
        var term = search.value.toLowerCase().trim();
        table.querySelectorAll('tbody tr').forEach(function (row) {
            row.hidden = !row.textContent.toLowerCase().includes(term);
        });
    });
});
