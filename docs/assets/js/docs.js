(function () {
  'use strict';

  var sidebar = document.getElementById('sidebar');
  var toggle = document.getElementById('menuToggle');
  var toc = document.getElementById('toc');
  var mq = window.matchMedia('(max-width: 980px)');

  var tables = document.querySelectorAll('.content table');
  Array.prototype.forEach.call(tables, function (table) {
    var headCells = table.querySelectorAll('thead th');
    if (!headCells.length) {
      return;
    }
    var labels = Array.prototype.map.call(headCells, function (th) {
      return th.textContent.trim();
    });
    Array.prototype.forEach.call(table.querySelectorAll('tbody tr'), function (row) {
      Array.prototype.forEach.call(row.children, function (cell, index) {
        if (cell.tagName === 'TD' && labels[index] && !cell.hasAttribute('data-label')) {
          cell.setAttribute('data-label', labels[index]);
        }
      });
    });
    table.classList.add('docs-cards');
  });

  function closeMenu() {
    if (!sidebar.classList.contains('open')) {
      return;
    }
    sidebar.classList.remove('open');
    document.body.classList.remove('menu-open');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.textContent = 'Содержание';
  }

  function openMenu() {
    document.documentElement.style.setProperty('--header-h', sidebar.offsetHeight + 'px');
    sidebar.classList.add('open');
    document.body.classList.add('menu-open');
    toggle.setAttribute('aria-expanded', 'true');
    toggle.textContent = 'Закрыть';
  }

  toggle.addEventListener('click', function () {
    if (sidebar.classList.contains('open')) {
      closeMenu();
    } else {
      openMenu();
    }
  });

  toc.addEventListener('click', function (event) {
    if (event.target.closest('a')) {
      closeMenu();
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closeMenu();
    }
  });

  function onBreakpointChange() {
    if (!mq.matches) {
      closeMenu();
    }
  }

  if (mq.addEventListener) {
    mq.addEventListener('change', onBreakpointChange);
  } else if (mq.addListener) {
    mq.addListener(onBreakpointChange);
  }

  var headings = Array.prototype.slice.call(document.querySelectorAll('.content h2[id], .content h3[id]'));
  var links = Array.prototype.slice.call(toc.querySelectorAll('.section-nav a[href^="#"]'));
  var linkById = {};

  links.forEach(function (link) {
    var id = link.getAttribute('href').slice(1);
    if (!linkById[id]) {
      linkById[id] = [];
    }
    linkById[id].push(link);
  });

  var lastActive = null;

  function setActive(id) {
    if (id === lastActive) {
      return;
    }
    lastActive = id;
    links.forEach(function (link) {
      link.classList.remove('active');
      link.removeAttribute('aria-current');
    });
    if (id && linkById[id]) {
      linkById[id].forEach(function (link) {
        link.classList.add('active');
        link.setAttribute('aria-current', 'true');
      });
    }
  }

  function updateActive() {
    if (!headings.length) {
      return;
    }
    var offset = mq.matches ? 86 : 24;
    var current = headings[0].id;
    for (var i = 0; i < headings.length; i++) {
      if (headings[i].getBoundingClientRect().top <= offset) {
        current = headings[i].id;
      } else {
        break;
      }
    }
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
      current = headings[headings.length - 1].id;
    }
    setActive(current);
  }

  var ticking = false;

  window.addEventListener('scroll', function () {
    if (ticking) {
      return;
    }
    ticking = true;
    window.requestAnimationFrame(function () {
      ticking = false;
      updateActive();
    });
  }, { passive: true });

  window.addEventListener('resize', updateActive);
  window.addEventListener('hashchange', function () {
    window.setTimeout(updateActive, 50);
  });

  updateActive();
})();
