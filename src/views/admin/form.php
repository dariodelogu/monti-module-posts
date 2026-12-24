<?php
	\Document::get()->title = $post->id ? __("Edit post") : __("New post");
	$this->parent(module_view("Admin::template"));
	$this->start_style();
?>
	<?php if($editor_type == "markdown"): ?>
		<style>
			.toastui-editor-toolbar {
				position: sticky;
				top: 50px;
				z-index: 30;
			}
		</style>
	<?php endif; ?>
<?php $this->stop_style(); ?>

<?php $this->start_section("admin_content") ?>
	<form method="POST" action="<?=$action?>">
		<?=csrf_input()?>
		<?=method_input($method ?? "POST")?>
		<?php if(\Session::get_message("posts_alternates_error")): ?>
			<div class="alert alert-danger"><?=\Session::get_message("posts_alternates_error")?></div>
		<?php endif; ?>
		<?php if(\Session::get_message("posts_parent_error")): ?>
			<div class="alert alert-danger"><?=\Session::get_message("posts_parent_error")?></div>
		<?php endif; ?>
		<?php if(\Session::get_message("posts_content_error")): ?>
			<div class="alert alert-danger"><?=\Session::get_message("posts_content_error")?></div>
		<?php endif; ?>
		<div class="row">
			<div class="col-lg-8">
				<div class="card mb-3">
					<div class="card-body">
						<h2 class="h6 mb-3"><?=__("Content")?></h2>
						<div class="mb-3">
							<label><?=__("Title")?></label>
							<div class="input-group">
								<?=view("HTMLelements/input-text", [
									"attributes" => [
										"name" => "post_title",
										"value" => $post->title,
										"required",
										"id" => "post-title"
									]
								])?>
								<?php if($post->id && $post->public_path !== null): ?>
									<a href="<?=htmlspecialchars($post->public_path)?>" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="<?=__("Open the post")?>">
										<i class="bi bi-box-arrow-up-right"></i>
									</a>
								<?php endif; ?>
							</div>
						</div>
						<div class="mb-3">
							<label><?=__("Subtitle")?></label>
							<?=view("HTMLelements/input-text", [
								"attributes" => [
									"name" => "post_subtitle",
									"value" => $post->subtitle,
								]
							])?>
						</div>
						<?php if($editor_type == "html"): ?>
							<div class="mb-3 mb-lg-0">
								<label><?=__("Content")?></label>
								<div>
									<?=view("HTMLelements/htmlarea", [
										"attributes" => [
											"name" => "post_content"
										],
										"content" => $post->content
									])?>
								</div>
							</div>
						<?php endif; ?>
						<?php if($editor_type == "markdown"): ?>
							<div class="mb-3 mb-lg-0">
								<label><?=__("Content")?></label>
								<div>
									<?=view("HTMLelements/markdownarea", [
										"var_name" => "mdarea",
										"attributes" => [
											"name" => "post_content"
										],
										"content" => $post->content
									])?>
								</div>
							</div>
						<?php endif; ?>
					</div>
				</div>
				<?=module_view("Posts::admin/children", ["post" => $post])?>
			</div>
			<div class="col-lg-4">
				<div class="card mb-3">
					<div class="card-body">
						<h2 class="h6 mb-3"><?=__("Publication")?></h2>
						<div class="mb-3">
							<div>
								<?=view("HTMLelements/checkbox", [
									"text" => __("Draft"),
									"checked" => $post->is_draft == 1,
									"attributes" => [
										"value" => 1,
										"name" => "post_is_draft",
									]
								])?>
							</div>
							<small><?=__("A draft is never available to visitors")?></small>
						</div>
						<div class="mb-3">
							<div>
								<?=view("HTMLelements/checkbox", [
									"text" => __("Hide post"),
									"checked" => $post->hidden,
									"attributes" => [
										"value" => 1,
										"name" => "post_hidden",
									]
								])?>
							</div>
							<small><?=__("A hidden post has no public page: it can still be a parent page")?></small>
						</div>
						<div class="mb-3">
							<label><?=__("Publish date")?></label>
							<?=view("HTMLelements/input-date", [
								"attributes" => [
									"value" => $post->publication_time ? $post->publication_time->format("Y-m-d H:i") : "",
									"name" => "post_publish_date",
								],
								"options" => [
									"clearable" => true,
									"enableTime" => true
								]
							])?>
							<small><?=__("Empty to publish immediately")?></small>
						</div>
						<?php if(count(\Project::get()->getLanguages()) > 1): ?>
							<div class="mb-3">
								<label><?=__("Language")?></label>
								<?=view("HTMLelements/select", [
									"empty" => false,
									"value" => $post->language ?? \Project::get()->getDefaultLanguage(),
									"attributes" => [
										"name" => "post_language",
										"required"
									],
									"options" => array_map(function($lang) {
										return [
											"text" => ucfirst($lang),
											"value" => $lang
										];
									}, \Project::get()->getLanguages())
								])?>
							</div>
						<?php endif; ?>
					</div>
				</div>
				<div class="card mb-3">
					<div class="card-body">
						<h2 class="h6 mb-3"><?=__("Organization")?></h2>
						<?php /* the categories are not saved yet
						<div class="mb-3">
							<label><?=__("Categories")?></label>
							<?=view("HTMLelements/select", [
								"options" => \App\Modules\Categories\Category::all()->map(function($c) {
									return [
										"text" => $c->title,
										"value" => $c->id
									];
								}),
								"empty" => false,
								"value" => $post->categories->pluck("id")->toArray(),
								"attributes" => [
									"name" => "post_categories[]",
									//"required",
									"multiple"
								],
							])?>
						</div>
						*/ ?>
						<div class="mb-3">
							<label><?=__("Type")?></label>
							<?=view("HTMLelements/select", [
								"empty" => false,
								"value" => $post->type,
								"attributes" => [
									"name" => "post_type",
									"required"
								],
								"options" => array_map(function($item, $index) {
									return [
										"text" => $item,
										"value" => $index
									];
								}, \App\Modules\Posts\Post::availableTypes(), array_keys(\App\Modules\Posts\Post::availableTypes()))
							])?>
						</div>
						<div class="mb-3">
							<label><?=__("Parent page")?></label>
							<?=view("HTMLelements/select2", [
								"options" => $post->parent ? [
									[
										"text" => $post->parent->title,
										"value" => $post->parent->id,
										"attributes" => [
											"data-slug" => $post->parent->current_slug
										]
									]
								] : [],
								"value" => $post->parent?->id ?? 0,
								"attributes" => [
									"name" => "post_parent_id",
									"id" => "post-parent"
								],
								"search_url" => url("posts.admin.search"),
								"params_function" => "postParentSearchParams",
								"select2_options" => [
									"allowClear" => true,
									"minimumInputLength" => 1
								]
							])?>
						</div>
						<div class="mb-3">
							<label><?=__("Slug")?></label>
							<?=view("HTMLelements/input-text", [
								"attributes" => [
									"name" => "post_slug",
									"value" => \Session::get_input("post_slug", basename($post->current_slug ?? "")),
									"required",
									"id" => "post-slug"
								]
							])?>
							<small id="post-slug-preview"><?=$post->current_slug !== null ? "/" . htmlspecialchars($post->current_slug) : ""?></small>
						</div>
					</div>
				</div>
				<div class="card mb-3">
					<div class="card-body">
						<h2 class="h6 mb-3"><?=__("SEO")?></h2>
						<div class="mb-3">
							<label><?=__("SEO title")?></label>
							<?=view("HTMLelements/input-text", [
								"attributes" => [
									"name" => "post_seo_title",
									"value" => $post->seo_title,
									"maxlength" => 100
								]
							])?>
						</div>
						<div class="mb-3">
							<label><?=__("SEO description")?></label>
							<?=view("HTMLelements/textarea", [
								"attributes" => [
									"name" => "post_seo_description",
									"maxlength" => 255,
									"rows" => 4
								],
								"content" => htmlspecialchars($post->seo_description ?? "")
							])?>
						</div>
						<?=view("HTMLelements/checkbox", [
							"text" => __("Exclude from sitemap"),
							"checked" => $post->exclude_from_sitemap,
							"attributes" => [
								"value" => 1,
								"name" => "post_exclude_from_sitemap",
							]
						])?>
					</div>
				</div>
				<?php if(count(\Project::get()->getLanguages()) > 1): ?>
					<div class="card mb-3">
						<div class="card-body">
							<h2 class="h6 mb-3"><?=__("Translations")?></h2>
							<div class="mb-3">
								<label><?=__("Alternates")?></label>
								<?php foreach(\Project::get()->getLanguages() as $lang): ?>
									<?php
										$alt = $post->alternates->where("language", $lang)->first();
									?>
									<div class="d-flex mb-3 post-alternate-row" data-lang="<?=$lang?>">
										<div><span class="input-group-text">
											<?php if($alt): ?>
												<a href="<?=url("posts.admin.edit", ["id" => $alt->id])?>" target="_blank"><?= $lang ?></a>
											<?php else: ?>
												<?= $lang ?>
											<?php endif; ?>
										</span></div>
										<div class="flex-fill">
										<?=view("HTMLelements/select2", [
											"options" => $alt ? [["text" => $alt->title, "value" => $alt->id]] : [],
											"value" => $alt ? $alt->id : 0,
											"attributes" => [
												"name" => "post_alternates[" . $lang . "]",
												"class" => "post-alternate",
												"data-lang" => $lang
											],
											"search_url" => url("posts.admin.search"),
											"params_function" => "postAlternateSearchParams"
										])?>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
				<?php endif; ?>
				<div class="card mb-3">
					<div class="card-body">
						<h2 class="h6 mb-3"><?=__("Attachments")?></h2>
						<div>
							<?=module_view("Files::uploader", [
								"name" => "post_files",
								"upload_url" => url("posts.admin.files.upload"),
								"files" => $post->files
							])?>
							<?=module_view("Posts::admin/cover_selector", [
								"files_name" => "post_files",
								"cover_file_id" => $post->cover_image?->id
							])?>
						</div>
					</div>
				</div>
			</div>
		</div>
		<div class="mt-3 text-end">
			<button type="submit" class="btn btn-success"><?=__("Save")?></button>
		</div>
	</form>
<?php $this->stop_section() ?>
<?php
	$this->start_script() ?>
	<script>
		//more parameters for the searches of the selects
		var postParentSearchParams = function() {
			return {
				exclude: [<?=$post->id ?? 0?>],
				filterLang: sjs('[name="post_language"]').first()?.value ?? ""
			};
		};
		var postAlternateSearchParams = function(select) {
			return {
				exclude: [<?=$post->id ?? 0?>],
				filterLang: [select.dataset.lang]
			};
		};

		sjs.documentReady(function() {
			//same rules of the server side slug
			const prepareSlug = function(text) {
				return text
				.toLowerCase()
				.normalize("NFD")
				.replace(/[\u0300-\u036f]/g, '')
				.replace(/\s+/g, "-")
				.replace(/-+/g, "-")
				.replace(/_+/g, "_")
				.replace(/[^a-zA-Zà-üÀ-Ü0-9_-]+/g, "");
			};
			const updateSlugPreview = function() {
				const ownSlug = prepareSlug(sjs("#post-slug").first().value);
				const selectedParent = $('#post-parent').select2('data')[0];
				//from the search results, or from the option printed with the page
				const parentSlug = selectedParent?.slug ?? selectedParent?.element?.dataset.slug;
				let fullSlug = ownSlug;
				if(parentSlug && ownSlug) {
					fullSlug = parentSlug + "/" + ownSlug;
				}
				sjs("#post-slug-preview").first().textContent = fullSlug ? "/" + fullSlug : "";
			};
			sjs("#post-slug").bind("input", updateSlugPreview);
			<?php if(!$post->id): ?>
				sjs("#post-title").bind("input", function() {
					sjs("#post-slug").first().value = prepareSlug(this.value);
					updateSlugPreview();
				});
			<?php endif; ?>
			<?php if(count(\Project::get()->getLanguages()) > 1): ?>
				const languageSelect = sjs('[name="post_language"]');
				//no alternate in the language of the post: the disabled select isn't sent
				const toggleAlternates = function() {
					sjs(".post-alternate-row").forEach(function() {
						const isPostLanguage = this.dataset.lang === languageSelect.first().value;
						sjs(this).toggleClass("d-flex", !isPostLanguage).toggleClass("d-none", isPostLanguage);
						sjs(this).find(".post-alternate").setProp("disabled", isPostLanguage);
					});
				};
				languageSelect.bind("change", toggleAlternates);
				toggleAlternates();
			<?php endif; ?>
			const parentSelect = $('#post-parent');
			parentSelect.on('change', updateSlugPreview);
			//the parent must be in the language of the post
			$('[name="post_language"]').on('change', function() {
				parentSelect.val(null).trigger('change');
			});
		});
	</script>
<?php $this->stop_script() ?>