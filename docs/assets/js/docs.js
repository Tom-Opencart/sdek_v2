document.addEventListener('DOMContentLoaded', function () {
  var tables = document.querySelectorAll('.markdown-body table');
  Array.prototype.forEach.call(tables, function (table) {
    var headCells = table.querySelectorAll('thead th');
    if (!headCells.length) {
      return;
    }
    var labels = Array.prototype.map.call(headCells, function (th) {
      return th.textContent.trim();
    });
    var rows = table.querySelectorAll('tbody tr');
    Array.prototype.forEach.call(rows, function (row) {
      Array.prototype.forEach.call(row.children, function (cell, index) {
        if (cell.tagName === 'TD' && labels[index]) {
          cell.setAttribute('data-label', labels[index]);
        }
      });
    });
    table.classList.add('docs-cards');
  });
});
