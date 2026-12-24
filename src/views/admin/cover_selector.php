<?php
	/**
	 * Lets the user choose the cover among the images of the uploader of the module Files.
	 * Print it after the uploader. The chosen image is sent as "<files_name>_main".
	 *
	 * @var string $files_name          Name of the field of the uploader
	 * @var int|null $cover_file_id     Id of the current cover
	 * @var string $cover_label         Text of the checkbox, "Cover" by default
	 */
	$files_name = $files_name ?? "post_files";
	$cover_file_id = $cover_file_id ?? null;
	$cover_label = $cover_label ?? __("Cover");
	$cover_input_id = "posts-cover-" . \App\Classes\Str::rand_letters_string();
?>
<input type="hidden" id="<?=$cover_input_id?>" name="<?=$files_name?>_main" value="<?=$cover_file_id ?: ""?>">

<?php $this->start_script() ?>
	<script>
		(function() {
			const filesName = <?=\App\Classes\Str::escape_js_value($files_name)?>;
			const coverLabel = <?=\App\Classes\Str::escape_js_value($cover_label)?>;
			const coverInput = document.getElementById(<?=\App\Classes\Str::escape_js_value($cover_input_id)?>);

			//only the cover is checked
			const checkCover = function() {
				document.querySelectorAll(".posts-cover-checkbox").forEach(function(checkbox) {
					checkbox.checked = checkbox.dataset.fileId === coverInput.value;
				});
			};

			document.addEventListener("filesUploader:itemBuilt", function(event) {
				const file = event.detail.file;
				if(event.detail.fieldName !== filesName || !file.isImage) {
					return;
				}
				const checkbox = document.createElement("input");
				checkbox.type = "checkbox";
				checkbox.className = "form-check-input me-1 posts-cover-checkbox";
				checkbox.dataset.fileId = file.id;
				checkbox.checked = coverInput.value === String(file.id);
				checkbox.addEventListener("change", function() {
					coverInput.value = checkbox.checked ? file.id : "";
					checkCover();
				});
				const label = document.createElement("label");
				label.className = "form-check-label small text-nowrap";
				label.append(checkbox, coverLabel);
				event.detail.item.appendChild(label);
			});

			//an image removed from the list can't stay the cover
			document.addEventListener("filesUploader:itemRemoved", function(event) {
				if(event.detail.fieldName === filesName && coverInput.value === String(event.detail.file.id)) {
					coverInput.value = "";
				}
			});
		})();
	</script>
<?php $this->stop_script() ?>
