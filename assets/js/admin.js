(function () {
	window.ftswCopyChecked = function (form) {
		var boxes = document.querySelectorAll('#the-list input[name="ids[]"]:checked');
		if (!boxes.length) {
			window.alert('Select one or more log entries first.');
			return false;
		}
		boxes.forEach(function (box) {
			var hidden = document.createElement('input');
			hidden.type = 'hidden';
			hidden.name = 'ids[]';
			hidden.value = box.value;
			form.appendChild(hidden);
		});
		return true;
	};
})();
