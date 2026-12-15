/* +blog Banners: sorteia uma campanha por slot, sem repetir campanha na mesma página. */
(function () {
	var usadas = [];
	document.querySelectorAll('.mb-slot[data-mb="1"]').forEach(function (slot) {
		var vivo = slot.querySelector(':scope > .mb-ban');
		var modelos = Array.prototype.slice.call(slot.querySelectorAll(':scope > template'));
		var ops = [];
		if (vivo) { ops.push({ id: vivo.getAttribute('data-campanha'), no: vivo }); }
		modelos.forEach(function (t) { ops.push({ id: t.getAttribute('data-campanha'), tpl: t }); });
		if (!ops.length) { return; }
		var livres = ops.filter(function (o) { return usadas.indexOf(o.id) < 0; });
		var base = livres.length ? livres : ops;
		var esc = base[Math.floor(Math.random() * base.length)];
		if (esc.tpl) {
			if (vivo) { slot.removeChild(vivo); }
			slot.insertBefore(esc.tpl.content.cloneNode(true), slot.firstChild);
		}
		modelos.forEach(function (t) { slot.removeChild(t); });
		usadas.push(esc.id);
		slot.setAttribute('data-mb', '0');
	});
})();
