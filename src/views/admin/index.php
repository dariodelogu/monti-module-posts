<?php
	\Document::get()->title = __("Posts list");
	$this->parent(module_view("Admin::template"));
	$can_create = \Auth::user()->can("posts.create");
?>

<?php $this->start_section("admin_content") ?>
	<?php if($can_create): ?>
	<div class="text-end">
		<a href="<?=url("posts.admin.new", ["content_type" => "html"])?>" class="btn btn-primary"><?=__("New HTML post")?></a>
		<a href="<?=url("posts.admin.new", ["content_type" => "markdown"])?>" class="btn btn-primary ms-3"><?=__("New Markdown post")?></a>
	</div>
	<?php endif; ?>
	<div class="row g-2 align-items-start mt-3">
		<?php if(count($languages) >= 2): ?>
			<div class="col-md-3">
				<label class="form-label"><?=__("Language")?></label>
				<?=view("HTMLelements/select", [
					"empty" => false,
					"value" => "all",
					"attributes" => [
						"name" => "language",
						"data-montitable-table" => "postsT",
						"data-montitable-events" => "change"
					],
					"options" => array_merge([
						[
							"text" => __("All"),
							"value" => "all"
						]
					], array_map(function($lang) {
						return [
							"text" => $lang,
							"value" => $lang
						];
					}, $languages))
				])?>
			</div>
		<?php endif; ?>
		<div class="col-md-3">
			<label class="form-label"><?=__("Type")?></label>
			<?php
				$type_options = [
					[
						"text" => __("All"),
						"value" => "all"
					]
				];
				foreach(\App\Modules\Posts\Post::availableTypes() as $type_value => $type_text) {
					$type_options[] = [
						"text" => $type_text,
						"value" => $type_value
					];
				}
			?>
			<?=view("HTMLelements/select", [
				"empty" => false,
				"value" => "all",
				"attributes" => [
					"name" => "type",
					"data-montitable-table" => "postsT",
					"data-montitable-events" => "change"
				],
				"options" => $type_options
			])?>
		</div>
		<div class="col-md-3">
			<label class="form-label"><?=__("Status")?></label>
			<?=view("HTMLelements/select2", [
				"empty" => false,
				"attributes" => [
					"name" => "status[]",
					"id" => "post-status-filter",
					"multiple" => "multiple",
					"data-montitable-table" => "postsT",
					"data-montitable-events" => "change"
				],
				"select2_options" => [
					"placeholder" => __("All")
				],
				"options" => [
					[
						"text" => __("Draft"),
						"value" => "draft"
					],
					[
						"text" => __("Published"),
						"value" => "published"
					],
					[
						"text" => __("Scheduled"),
						"value" => "scheduled"
					],
					[
						"text" => __("Hidden"),
						"value" => "hidden"
					]
				]
			])?>
		</div>
	</div>
	<div class="mt-3">
		<?=view("HTMLelements/table", [
			"advanced" => true,
			"var_name" => "postsT",
			"columns" => [
				__("Language"),
				__("Title"),
				__("User"),
				__("Status"),
				__("Actions")
			],
			"options" => [
				"remoteURL" => url("posts.admin.index_data")
			]
		])?>
	</div>
<?php $this->stop_section() ?>
<?php $this->start_script() ?>
	<script>
		sjs.documentReady(function() {
			//select2 triggers jQuery events only, the table listens to the native ones
			$("#post-status-filter").on("select2:select select2:unselect", function() {
				this.dispatchEvent(new Event("change"));
			});

			postsT.onRender = function(row, data) {
				sjs('a.delete').clearListeners().bind("click", function(e) {
					e.preventDefault();
					var that = this;
					modal.confirm({
						confirm: function() {
							sjs.ajax({
								url: '<?=url("posts.admin.delete", ["id" => "__REPLACE__"])?>'.replace("__REPLACE__", that.getAttribute('data-model')),
								type: 'POST',
								dataType: 'json',
								success: function(r) {
									if(r.result) {
										notify.success();
										postsT.render();
									}
									else {
										notify.error({title: r.error});
									}
								},
								error: function() {
									notify.error();
								}
							});
						}
					});
				});
			}
		});
	</script>
<?php $this->stop_script() ?>