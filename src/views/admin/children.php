<?php $this->start_style(); ?>
	<style>
		.post-child-handle {
			cursor: grab;
		}

		#post-children-list:not(:has(li)) + .post-children-empty {
			display: block !important;
		}
	</style>
<?php $this->stop_style(["id" => "post-children-style"]) ?>

<?php if(\Session::get_message("posts_children_error")): ?>
	<div class="alert alert-danger"><?=\Session::get_message("posts_children_error")?></div>
<?php endif; ?>
<div class="card mb-3">
	<div class="card-body">
		<h2 class="h6 mb-3"><?=__("Child pages")?></h2>
		<ul class="list-group mb-2" id="post-children-list"><?php foreach($post->children as $child): ?>
			<li class="list-group-item d-flex align-items-center gap-2">
				<i class="bi bi-grip-vertical post-child-handle" title="<?=__("Drag to reorder")?>"></i>
				<a class="flex-grow-1 post-child-title" href="<?=url("posts.admin.edit", ["id" => $child->id])?>" target="_blank"><?=htmlspecialchars($child->title)?></a>
				<input type="hidden" name="post_children[]" value="<?=$child->id?>">
				<button type="button" class="btn-close post-child-remove" aria-label="<?=__("Remove")?>" title="<?=__("Remove")?>"></button>
			</li>
		<?php endforeach; ?></ul>
		<p class="post-children-empty d-none text-body-secondary"><?=__("No child pages")?></p>
		<label for="post-child-search"><?=__("Add a child page")?></label>
		<?=view("HTMLelements/select2", [
			"attributes" => [
				"id" => "post-child-search"
			],
			"empty" => false,
			"search_url" => url("posts.admin.search"),
			"params_function" => "postChildSearchParams",
			"select2_options" => [
				"minimumInputLength" => 1
			]
		])?>
	</div>
</div>

<?php $this->start_script() ?>
	<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<?php $this->stop_script(["id" => "sortable-js"]) ?>

<?php $this->start_script() ?>
	<script>
		var postChildSearchParams = function() {
			var listedIds = sjs("#post-children-list input").map(function(input) {
				return input.value;
			});
			return {
				exclude: [<?=$post->id ?? 0?>].concat(listedIds),
				filterLang: sjs('[name="post_language"]').first()?.value ?? ""
			};
		};

		sjs.documentReady(function() {
			var childrenList = sjs("#post-children-list").first();
			//select2 events need jQuery
			var childSearch = $("#post-child-search");

			new Sortable(childrenList, {
				handle: ".post-child-handle",
				animation: 150
			});

			sjs(childrenList).bind("click", function(e) {
				var removeButton = e.target.closest(".post-child-remove");
				if(removeButton) {
					removeButton.closest("li").remove();
				}
			});

			var escapeHtml = function(value) {
				var container = document.createElement("div");
				container.textContent = value;
				return container.innerHTML;
			};

			var buildChild = function(post) {
				var editUrl = "<?=url("posts.admin.edit", ["id" => "__REPLACE__"])?>".replace("__REPLACE__", post.id);
				return `
					<li class="list-group-item d-flex align-items-center gap-2">
						<i class="bi bi-grip-vertical post-child-handle" title="<?=__("Drag to reorder")?>"></i>
						<a class="flex-grow-1 post-child-title" href="` + editUrl + `" target="_blank">` + escapeHtml(post.text) + `</a>
						<input type="hidden" name="post_children[]" value="` + post.id + `">
						<button type="button" class="btn-close post-child-remove" aria-label="<?=__("Remove")?>" title="<?=__("Remove")?>"></button>
					</li>
				`;
			};

			childSearch.on("select2:select", function(e) {
				sjs(childrenList).appendHTML(buildChild(e.params.data));
				childSearch.val(null).trigger("change");
			});
		});
	</script>
<?php $this->stop_script() ?>
