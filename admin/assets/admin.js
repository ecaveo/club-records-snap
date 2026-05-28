// Drag-and-drop wiring for the screenshot dropzone.
(function(){
	var dz = document.getElementById('crs-dropzone');
	var input = document.getElementById('crs-screenshot');
	if (!dz || !input) return;
	['dragenter','dragover'].forEach(function(ev){
		dz.addEventListener(ev, function(e){ e.preventDefault(); e.stopPropagation(); dz.classList.add('dragover'); });
	});
	['dragleave','drop'].forEach(function(ev){
		dz.addEventListener(ev, function(e){ e.preventDefault(); e.stopPropagation(); dz.classList.remove('dragover'); });
	});
	dz.addEventListener('drop', function(e){
		if (e.dataTransfer && e.dataTransfer.files.length) {
			input.files = e.dataTransfer.files;
		}
	});
})();
