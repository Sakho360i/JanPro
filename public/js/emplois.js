// JàngPro — Emplois du temps : changement de classe depuis la liste déroulante.
(function () {
    var select = document.querySelector('select[data-go]');
    if (!select) return;
    select.addEventListener('change', function () {
        window.location.href = select.getAttribute('data-go').replace('__ID__', encodeURIComponent(select.value));
    });
})();
