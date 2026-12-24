<?php
	namespace App\Modules\Posts;

	use App\System\Http\ServerRequest;
	use App\System\Project;
	use App\System\Translation\Language;
	use Illuminate\Database\Schema\Blueprint;

	class Posts extends \App\System\MVC\Controller {
		
		/**
		 * @return     array  List of arrays with "name" and "name_display"
		 */
		public function permissions(): array {
			return [
				[
					"name" => "posts.show",
					"name_display" => "Show posts"
				],
				[
					"name" => "posts.create",
					"name_display" => "Create posts"
				],
				[
					"name" => "posts.edit",
					"name_display" => "Edit posts"
				],
				[
					"name" => "posts.delete",
					"name_display" => "Delete posts"
				],
				[
					"name" => "posts.admin.files.upload",
					"name_display" => "Upload files"
				]
			];
		}

		public function setup(array $options = []) {
			$this->copyResources("Posts", [
				"only" => [
					"config"
				]
			]);
		}

		public function setupDatabase(array $options = []) {
			$schema = \App\System\Database::schema();

			if(!$schema->hasTable("posts")) {
				$schema->create("posts", function(Blueprint $table) {
					$table->integer("id", true);
					$table->string("title", 100);
					$table->string("subtitle")->nullable();
					$table->string("seo_title", 100)->nullable();
					$table->string("seo_description")->nullable();
					$table->text("content");
					$table->enum("content_type", [
						"html",
						"markdown"
					])->nullable()->default("html");
					$table->enum("type", [
						"page",
						"post"
					])->nullable()->default("post");
					$table->boolean("is_draft")->default(false);
					$table->string("language", 5)->default("en");
					$table->string("multilang_model_key", 40)->nullable();
					$table->integer("cover_file_id")->nullable();
					$table->integer("parent_id")->nullable();
					$table->integer("order_index")->default(0);
					$table->boolean("exclude_from_sitemap")->default(false);
					$table->boolean("hidden")->default(false);
					$table->dateTime("publication_time")->nullable();
					$table->integer("views")->default(0);
					$table->dateTime("created_at")->useCurrent();
					$table->dateTime("updated_at")->useCurrent()->useCurrentOnUpdate();
					$table->dateTime("deleted_at")->nullable();
					$table->integer("creation_user");
					$table->index(["creation_user", "language", "multilang_model_key"]);
					$table->index("parent_id");
				});
			}
		}

		public function boot_admin() {
			\App\Modules\Admin\MenuComposer\MenuComposer::push([
				"title" => __("Posts"),
				"link" => url("posts.admin.index"),
				"icon" => "bi bi-pen",
				"can" => "posts.show"
			], "posts");
		}

		/**
		 * @return     mixed  Module view "Posts::admin/index"
		 */
		public function admin_index() {
			return module_view("Posts::admin/index", [
				"languages" => Project::get()->getLanguages()
			]);
		}

		/**
		 * 400 if the filters are not valid.
		 * @param      ServerRequest  $request  Table request
		 * @return     array  MontiTable response
		 */
		public function admin_index_data(ServerRequest $request) {
			$v = validator($request->all(), [
				"language" => ["nullable", "string", "in:all," . implode(",", Project::get()->getLanguages())],
				"status" => ["nullable", "array"],
				"status.*" => ["string", "in:draft,published,scheduled,hidden"],
				"type" => ["nullable", "string", "in:all," . implode(",", array_keys(Post::availableTypes()))],
			]);
			abort_if(!$v->success(), 400);

			$language = (string)$request->input("language", "all");
			$statuses = (array)$request->input("status", []);
			$type = (string)$request->input("type", "all");

			$model = Post::join("users", "users.id", "=", "posts.creation_user")
			->selectRaw("posts.*");

			if($language !== "all") {
				$model->where("posts.language", $language);
			}

			if($type !== "all") {
				$model->where("posts.type", $type);
			}

			//a post can have more states, it must have all the chosen ones
			if(in_array("draft", $statuses)) {
				$model->where("posts.is_draft", 1);
			}
			if(in_array("published", $statuses)) {
				$model->where("posts.is_draft", 0)
					->where(function($q) {
						$q->whereNull("posts.publication_time")->orWhere("posts.publication_time", "<=", \Carbon\Carbon::now());
					});
			}
			if(in_array("scheduled", $statuses)) {
				$model->where("posts.is_draft", 0)
					->where("posts.publication_time", ">", \Carbon\Carbon::now());
			}
			if(in_array("hidden", $statuses)) {
				$model->where("posts.hidden", 1);
			}

			$dt = new \App\Classes\MontiTable($model, $request);
			$dt->setColumnsOrder([
				"posts.language",
				"posts.title",
				"users.username",
				"posts.is_draft",
				"posts.title",
			]);
			$can_edit = \Auth::user()->can("posts.edit");
			$can_delete = \Auth::user()->can("posts.delete");
			$dt->parseRows(function($item) use ($can_edit, $can_delete) {
				$status_badges = [
					'<span class="badge text-bg-success">' . __("Published") . '</span>'
				];
				if($item->is_draft) {
					$status_badges = [
						'<span class="badge text-bg-info">' . __("Draft") . '</span>'
					];
				}
				else if($item->publication_time?->isFuture()) {
					$status_badges = [
						'<span class="badge text-bg-warning">' . __("Scheduled") . '</span>'
					];
				}
				if($item->getAttribute("hidden")) {
					$status_badges[] = '<span class="badge text-bg-secondary">' . __("Hidden") . '</span>';
				}
				$edit_btn = "";
				if($can_edit) {
					$edit_btn = '<a href="' . url("posts.admin.edit", ["id" => $item->id]) . '" class="btn rounded-0 text-primary font-weight-bold edit">'. __("Edit") .'</a>';
				}
				$delete_btn = "";
				if($can_delete) {
					$delete_btn = '<a href="#" data-model="' . $item->id . '" class="btn rounded-0 text-danger font-weight-bold delete">'. __("Delete") .'</a>';
				}
				$title_cell = htmlspecialchars($item->title);
				if($item->public_path !== null) {
					$title_cell = '<a href="' . htmlspecialchars($item->public_path) . '" target="_blank" rel="noopener">' . $title_cell . '</a>';
				}
				return [
					$item->language,
					$title_cell,
					$item->creationUser->username,
					implode(" ", $status_badges),
					'<div class="text-right">' . $edit_btn . $delete_btn . '</div>'
				];
			});
			return $dt->getResponseArray();
		}

		/**
		 * @param      string  $editor_type  Content type: "html" or "markdown"
		 * @return     mixed  Module view "Posts::admin/form"
		 */
		public function admin_new($editor_type) {
			\Document::get()->title = Project::get()->name . " - Admin - " . \Auth::user()->username;
			$post = new Post();
			$post->is_draft = true;
			$this->restoreFormInputs($post);
			return module_view("Posts::admin/form", [
				"post" => $post,
				"action" => url("posts.admin.store", ["content_type" => $editor_type]),
				"method" => "POST",
				"editor_type" => $editor_type
			]);
		}

		/**
		 * Runs in a transaction, the request must be already validated. Null on failure.
		 * @param      ServerRequest  $request  Submitted request
		 * @param      string  $content_type  "html" or "markdown"
		 * @return     Post|null  Null if the saving fails
		 */
		public function createPost(ServerRequest $request, string $content_type): ?Post {
			$post = new Post();
			$post->content_type = $content_type;
			$post->multilang_model_key = \App\Classes\Str::rand_str();
			$post->creation_user = \Auth::id();
			$this->setPostData($request, $post);
			$post->order_index = $this->getNextOrderIndex($post->parent_id);
			$t = \DB::transaction(function() use ($post, $request) {
				//the id is needed for alternates and files
				$post->save();
				$this->syncAlternates($post, $request->input("post_alternates", []));
				$post->syncFiles((array)$request->input("post_files", []));
				$this->setCover($post, (int)$request->input("post_files_main"));
				$post->save();
				$this->setSlug($post, $request->input("post_slug"));
				$this->syncChildren($post, $request);
				$this->syncChildrenSlugs($post);
				return true;
			});
			if(!$t->result) {
				return null;
			}
			$post->refreshContentAnalysis();
			return $post;
		}

		/**
		 * Runs in a transaction, the request must be already validated.
		 * @param      Post  $post  Post to update
		 * @param      ServerRequest  $request  Submitted request
		 * @return     bool
		 */
		public function savePost(Post $post, ServerRequest $request): bool {
			$this->setPostData($request, $post);
			$t = \DB::transaction(function() use ($post, $request) {
				$this->syncAlternates($post, $request->input("post_alternates", []));
				$post->syncFiles((array)$request->input("post_files", []));
				$this->setCover($post, (int)$request->input("post_files_main"));
				$post->save();
				$this->setSlug($post, $request->input("post_slug"));
				$this->syncChildren($post, $request);
				$this->syncChildrenSlugs($post);
				return true;
			});
			if(!$t->result) {
				return false;
			}
			$post->refreshContentAnalysis();
			return true;
		}

		/**
		 * @param      ServerRequest  $request  Submitted request
		 * @param      string  $editor_type  Content type: "html" or "markdown"
		 * @return     \App\System\Http\RedirectResponse  To the edit page, or back to the form on errors
		 */
		public function admin_store(ServerRequest $request, $editor_type) {
			if(!$this->validatePost($request)->success()) {
				return redirect(url("posts.admin.new", ["content_type" => $editor_type]), [
					"with_inputs" => true
				]);
			}
			$request = ServerRequest::get();
			if(!$this->hasValidAlternates($request)) {
				return redirect(url("posts.admin.new", ["content_type" => $editor_type]), [
					"with_inputs" => true,
					"messages" => [
						"posts_alternates_error" => __("Only one alternate for every language is allowed, different from the language of the post")
					]
				]);
			}
			if(!$this->hasValidParent($request)) {
				return redirect(url("posts.admin.new", ["content_type" => $editor_type]), [
					"with_inputs" => true,
					"messages" => [
						"posts_parent_error" => __("The parent must be in the same language of the post and can't be one of its children")
					]
				]);
			}
			if(!$this->hasValidChildren($request)) {
				return redirect(url("posts.admin.new", ["content_type" => $editor_type]), [
					"with_inputs" => true,
					"messages" => [
						"posts_children_error" => __("The child pages must be in the same language of the post and can't be one of its parents")
					]
				]);
			}
			if(!ContentPolicy::accepts($editor_type, (string)$request->input("post_content"))) {
				return redirect(url("posts.admin.new", ["content_type" => $editor_type]), [
					"with_inputs" => true,
					"messages" => [
						"posts_content_error" => __("You can't insert HTML in the content")
					]
				]);
			}
			$post = $this->createPost($request, $editor_type);
			if($post !== null) {
				return redirect(url("posts.admin.edit", ["id" => $post->id]));
			}
			return redirect(url("posts.admin.new", ["content_type" => $editor_type]), [
				"with_inputs" => true
			]);
		}

		/**
		 * @param      int|string  $id  Post id
		 * @return     mixed  Module view "Posts::admin/form"
		 */
		public function admin_edit($id) {
			$post = Post::findOr404($id);
			$this->restoreFormInputs($post);
			return module_view("Posts::admin/form", [
				"post" => $post,
				"action" => url("posts.admin.update", ["id" => $post->id]),
				"method" => "PATCH",
				"editor_type" => $post->content_type
			]);
		}

		/**
		 * @param      ServerRequest  $request  Submitted request
		 * @param      int|string  $id  Post id
		 * @return     \App\System\Http\RedirectResponse  To the edit page
		 */
		public function admin_update(ServerRequest $request, $id) {
			$post = Post::findOr404($id);
			if(!$this->validatePost($request)->success()) {
				return redirect(url("posts.admin.edit", ["id" => $post->id]), [
					"with_inputs" => true
				]);
			}
			$request = ServerRequest::get();
			if(!$this->hasValidAlternates($request)) {
				return redirect(url("posts.admin.edit", ["id" => $post->id]), [
					"with_inputs" => true,
					"messages" => [
						"posts_alternates_error" => __("Only one alternate for every language is allowed, different from the language of the post")
					]
				]);
			}
			if(!$this->hasValidParent($request, $post)) {
				return redirect(url("posts.admin.edit", ["id" => $post->id]), [
					"with_inputs" => true,
					"messages" => [
						"posts_parent_error" => __("The parent must be in the same language of the post and can't be one of its children")
					]
				]);
			}
			if(!$this->hasValidChildren($request, $post)) {
				return redirect(url("posts.admin.edit", ["id" => $post->id]), [
					"with_inputs" => true,
					"messages" => [
						"posts_children_error" => __("The child pages must be in the same language of the post and can't be one of its parents")
					]
				]);
			}
			if(!ContentPolicy::accepts($post->content_type, (string)$request->input("post_content"))) {
				return redirect(url("posts.admin.edit", ["id" => $post->id]), [
					"with_inputs" => true,
					"messages" => [
						"posts_content_error" => __("You can't insert HTML in the content")
					]
				]);
			}
			if($this->savePost($post, $request)) {
				return redirect(url("posts.admin.edit", ["id" => $post->id]));
			}
			return redirect(url("posts.admin.edit", ["id" => $post->id]), [
				"with_inputs" => true
			]);
		}

		/**
		 * Refills the post with the typed values after a failed save, without saving.
		 * @param      Post  $post  Post shown in the form
		 */
		private function restoreFormInputs(Post $post): void {
			$inputs = \Session::get("inputs");
			if(!$inputs) {
				return;
			}
			//a wrong date can't be assigned: the saved one stays
			$publish_date = trim($inputs["post_publish_date"] ?? "");
			if($publish_date !== "" && !\DateTime::createFromFormat("Y-m-d H:i", $publish_date)) {
				$inputs["post_publish_date"] = $post->publication_time?->format("Y-m-d H:i");
			}
			$this->setPostData(ServerRequest::get()->withQueryParams([])->withParsedBody($inputs), $post);

			$alternate_ids = array_filter((array)($inputs["post_alternates"] ?? []));
			$post->setRelation("alternates", Post::whereIn("id", $alternate_ids)->get());

			$child_ids = array_map("intval", (array)($inputs["post_children"] ?? []));
			$children = Post::whereIn("id", $child_ids)->get();
			$post->setRelation("children", $children->sortBy(fn($child) => array_search($child->id, $child_ids))->values());

			//new uploads are still temporary files
			$file_ids = array_map("intval", (array)($inputs["post_files"] ?? []));
			$files = \App\Modules\Files\File::withoutGlobalScope("exclude_tmp")->whereIn("id", $file_ids)->get();
			$attached_ids = $post->files()->pluck("files.id")->all();
			$files = $files->filter(fn($file) => $file->isOwnUpload() || in_array($file->id, $attached_ids));
			$post->setRelation("files", $files->sortBy(fn($file) => array_search($file->id, $file_ids))->values());
			$post->cover_file_id = (int)($inputs["post_files_main"] ?? 0) ?: null;
		}

		/**
		 * Listeners of "posts.onValidation" can add rules.
		 * @param      ServerRequest  $request  Submitted request
		 * @return     \App\System\Validator\Validator
		 */
		public function validatePost($request) {
			$langs = Project::get()->getLanguages();
			//single language: always that one
			if(count($langs) < 2) {
				$request = $request->add("post_language", $langs[0]);
			}

			$validation = new \stdClass();
			$validation->rules = [
				"post_parent_id" => ["nullable", "integer"],
				"post_children" => ["nullable", "array"],
				"post_children.*" => ["required", "integer"],
				"post_title" => ["required", "string", "max:100"],
				"post_subtitle" => ["nullable", "string", "max:255"],
				"post_seo_title" => ["nullable", "string", "max:100"],
				"post_seo_description" => ["nullable", "string", "max:255"],
				"post_content" => ["required", "string"],
				"post_publish_date" => ["nullable", "date:Y-m-d H:i"],
				"post_is_draft" => ["nullable", "boolean"],
				"post_language" => ["required", "string", "in:" . implode(",", $langs)],
				"post_categories" => ["nullable", "array"],
				"post_categories.*" => ["nullable", "integer"],
				"post_type" => ["required", "string", "in:post,page"],
				"post_slug" => ["required", "string"],
				"post_alternates" => ["nullable", "array"],
				"post_alternates.*" => ["nullable", "integer"],
				"post_files" => ["nullable", "array"],
				"post_files.*" => ["nullable", "integer"],
				"post_files_main" => ["nullable", "integer"],
			];
			\App\System\Events\Manager::getEvent("posts.onValidation")->dispatch($validation, $request);

			return validator($request->all(), $validation->rules);
		}

		/**
		 * Dispatches "posts.onSetData", does not save.
		 * @param      ServerRequest  $request  Submitted request
		 * @param      Post  $post  Post to fill
		 * @return     Post
		 */
		private function setPostData($request, $post) {
			$post->title = $request->input("post_title");
			$post->subtitle = $request->input("post_subtitle");
			$post->seo_title = $request->input("post_seo_title") ?: null;
			$post->seo_description = $request->input("post_seo_description") ?: null;
			$post->content = ContentPolicy::clean((string)$post->content_type, (string)$request->input("post_content"));
			$post->type = $request->input("post_type");
			$post->is_draft = $request->filled("post_is_draft");
			$post->language = $request->input("post_language");
			$post->publication_time = trim($request->input("post_publish_date", "")) ?: null;
			$post->parent_id = (int)$request->input("post_parent_id") ?: null;
			$post->exclude_from_sitemap = $request->filled("post_exclude_from_sitemap");
			$post->hidden = $request->filled("post_hidden");
			//listeners assign their own attributes, without saving
			\App\System\Events\Manager::getEvent("posts.onSetData")->dispatch($post, $request);
			return $post;
		}

		//no alternate in the post language, one per other language
		/**
		 * No alternate in the post language, at most one for every other language.
		 * @param      ServerRequest  $request  Submitted request
		 * @return     bool
		 */
		public function hasValidAlternates($request) {
			$alternate_ids = array_filter($request->input("post_alternates", []));
			$alternate_languages = Post::whereIn("id", $alternate_ids)->pluck("language");
			if($alternate_languages->contains($request->input("post_language"))) {
				return false;
			}
			return $alternate_languages->duplicates()->isEmpty();
		}

		/**
		 * Parent with the same language and no loops. A post with children cannot change language.
		 * @param      ServerRequest  $request  Submitted request
		 * @param      Post|null  $post  Post being edited, null for a new one
		 * @return     bool
		 */
		public function hasValidParent($request, ?Post $post = null): bool {
			$language = $request->input("post_language");
			$parent_id = (int)$request->input("post_parent_id");
			$is_new_post = $post === null;

			if(!$is_new_post) {
				$has_children_in_other_language = Post::where("parent_id", $post->id)
					->where("language", "!=", $language)
					->exists();
				if($has_children_in_other_language) {
					return false;
				}
			}

			if($parent_id === 0) {
				return true;
			}

			$parent = Post::where("language", $language)->find($parent_id);
			if($parent === null) {
				return false;
			}

			if($is_new_post) {
				return true;
			}

			$is_itself = $parent->id === $post->id;
			$is_descendant = $parent->ancestors->contains("id", $post->id);
			return !$is_itself && !$is_descendant;
		}

		/**
		 * Children with the same language, neither the post nor its ancestors.
		 * @param      ServerRequest  $request  Submitted request
		 * @param      Post|null  $post  Post being edited, null for a new one
		 * @return     bool
		 */
		public function hasValidChildren($request, ?Post $post = null): bool {
			$child_ids = array_unique(array_map("intval", (array)($request->input("post_children") ?? [])));
			if(empty($child_ids)) {
				return true;
			}

			$forbidden_ids = [];
			if($post !== null) {
				$forbidden_ids[] = $post->id;
			}
			$parent = Post::find((int)$request->input("post_parent_id"));
			if($parent !== null) {
				$forbidden_ids[] = $parent->id;
				$forbidden_ids = array_merge($forbidden_ids, $parent->ancestors->pluck("id")->all());
			}
			if(!empty(array_intersect($child_ids, $forbidden_ids))) {
				return false;
			}

			$same_language_count = Post::whereIn("id", $child_ids)
				->where("language", $request->input("post_language"))
				->count();
			return $same_language_count === count($child_ids);
		}

		/**
		 * Without the field the post is left with no children.
		 * @param      Post  $post  Parent post
		 * @param      ServerRequest  $request  Submitted request
		 */
		private function syncChildren(Post $post, $request): void {
			$child_ids = array_values(array_unique(array_map("intval", (array)($request->input("post_children") ?? []))));

			$current_ids = $post->children()->pluck("posts.id")->all();
			foreach(Post::whereIn("id", array_diff($current_ids, $child_ids))->get() as $removed_child) {
				$this->detachChild($removed_child);
			}

			//the order changes only if a child is added or moved
			if($child_ids === array_values(array_intersect($current_ids, $child_ids))) {
				return;
			}

			foreach($child_ids as $position => $child_id) {
				$child = Post::findOrFail($child_id);
				$child->parent_id = $post->id;
				$child->order_index = $position + 1;
				$child->save();
			}
		}

		/**
		 * Also updates the slugs of the child and its descendants.
		 * @param      Post  $child  Post to detach
		 */
		private function detachChild(Post $child): void {
			$child->parent_id = null;
			$child->save();
			if($child->current_slug !== null) {
				$this->setSlug($child, basename($child->current_slug));
				$this->syncChildrenSlugs($child);
			}
		}

		/**
		 * @param      int|null  $parent_id  Parent id, null for the root posts
		 * @return     int
		 */
		private function getNextOrderIndex(?int $parent_id): int {
			return (int)Post::where("parent_id", $parent_id)->max("order_index") + 1;
		}

		/**
		 * Gives the post and its alternates the same new "multilang_model_key".
		 * @param      Post  $post  Post
		 * @param      array  $alternates  Ids of the alternates
		 */
		private function syncAlternates($post, $alternates) {
			Post::whereIn("id", array_merge([$post->id], array_filter($alternates)))->update(["multilang_model_key" => \App\Classes\Str::rand_str()]);
		}

		/**
		 * Prefixed by the parent slug and made unique.
		 * @param      Post  $post  Post already saved
		 * @param      string  $raw_slug  Text of the slug
		 * @return     \App\Modules\Slugs\Slug
		 */
		private function setSlug($post, $raw_slug) {
			$clean_slug = \App\Modules\Slugs\Slug::prepare($raw_slug);
			//a text without letters nor numbers would give an empty address
			if($clean_slug === "") {
				$clean_slug = strtolower(\App\Classes\Str::rand_str());
			}
			//the slug of a child starts with the one of its parent
			$parent_slug = $post->parent_id ? Post::find($post->parent_id)?->current_slug : null;
			if($parent_slug !== null) {
				$clean_slug = $parent_slug . "/" . $clean_slug;
			}
			$slug = $clean_slug;
			$loop = 0;
			$max_loops = 10;
			$own_slugs = [
				"exclude" => [
					$post->id ?? 0
				],
				"model_type" => "\\" . \App\Modules\Posts\Post::class
			];
			while(\App\Modules\Slugs\Slug::exists($slug, $own_slugs) && $loop < $max_loops) {
				$slug = $clean_slug . "-" . \App\Modules\Slugs\Slug::getProgressive($clean_slug);
				$loop++;
			}
			if($loop == $max_loops) {
				$slug = \App\Classes\Str::rand_str();
			}
			$s = \App\Modules\Slugs\Slug::firstOrNew(["title" => $slug]);
			$s->model_type = "\\" . \App\Modules\Posts\Post::class;
			$s->model_id = $post->id;
			$s->created_at = \Carbon\Carbon::now();
			$s->save();
			$post->unsetRelation("slugs");
			return $s;
		}

		/**
		 * The old slugs are kept and redirect.
		 * @param      Post  $parent  Parent post
		 * @param      array  $visited_ids  Ids already visited, against loops in the data
		 */
		private function syncChildrenSlugs(Post $parent, array $visited_ids = []): void {
			//against loops in the data
			$is_already_visited = in_array($parent->id, $visited_ids);
			$max_depth = 20;
			$is_too_deep = count($visited_ids) >= $max_depth;
			if($is_already_visited || $is_too_deep) {
				return;
			}
			$visited_ids[] = $parent->id;

			$children = Post::where("parent_id", $parent->id)->get();
			foreach($children as $child) {
				$current_slug = $child->current_slug;
				if($current_slug === null) {
					continue;
				}

				$own_segment = basename($current_slug);
				$expected_slug = $parent->current_slug . "/" . $own_segment;
				if($current_slug === $expected_slug) {
					continue;
				}

				$this->setSlug($child, $own_segment);
				//new sitemap lastmod
				$child->touch();
				$this->syncChildrenSlugs($child, $visited_ids);
			}
		}

		/**
		 * The file must be an image of the post, else no cover. Does not save.
		 * @param      Post  $post  Post
		 * @param      int  $file_id  File id
		 */
		private function setCover(Post $post, int $file_id): void {
			$cover_file = $post->files->first(fn($file) => $file->id === $file_id && $file->is_image);
			$post->cover_file_id = $cover_file?->id;
		}

		/**
		 * Soft deletes the post, removes slugs and category links, detaches the children.
		 * Listeners of "posts.onDelete" can block it.
		 * @param      int|string  $id  Post id
		 * @return     array  "result" (bool) and "error" (string)
		 */
		public function admin_delete($id) {
			$post = Post::findOr404($id);
			//listeners add a message to block the deletion
			$errors = collect();
			\App\System\Events\Manager::getEvent("posts.onDelete")->dispatch($post, $errors);
			if($errors->isNotEmpty()) {
				return [
					"result" => false,
					"error" => $errors->implode(" ")
				];
			}
			//the table exists only with the module Categories
			if(\DB::schema()->hasTable("models_categories")) {
				\DB::table("models_categories")->where("model_id", $id)->where("model_type", "\\" . \App\Modules\Posts\Post::class)->delete();
			}
			\App\Modules\Slugs\Slug::where("model_id", $id)->where("model_type", "\\" . \App\Modules\Posts\Post::class)->delete();
			foreach(Post::where("parent_id", $post->id)->get() as $child) {
				$this->detachChild($child);
			}
			$is_deleted = (bool)$post->delete();
			return [
				"result" => $is_deleted,
				"error" => $is_deleted ? "" : __("The post could not be deleted")
			];
		}

		/**
		 * Previous and non canonical paths redirect with 301.
		 * Views: "page_view" and "article_view" of config/posts.php.
		 * @param      string  $slug  Requested slug
		 * @return     mixed  Post view or redirect
		 */
		public function show(string $slug) {
			$post = Post::whereHas("slugs", fn($query) => $query->where("title", $slug))->first();
			abort_if(!$post?->is_visible, 404);
			if(Language::urlPrefixEnabled()) {
				$post = $post->getAlternatesByLang(Language::get(), true)->first();
				abort_if(!$post, 404);
			}

			$request_uri = ServerRequest::get()->getUri();
			//another module can serve the page elsewhere
			$canonical_path = $post->public_path ?? $post->getUrlPath();
			if(rtrim($request_uri->getPath(), "/") !== $canonical_path) {
				$query = $request_uri->getQuery();
				return redirect($canonical_path . ($query !== "" ? "?" . $query : ""), [], 301);
			}

			Language::set($post->language, true);
			$view_name = config("posts.page_view", "Posts::page");
			if($post->type === "post") {
				//a custom page view is used for articles too
				$view_name = config("posts.article_view", config("posts.page_view", "Posts::article"));
			}
			$data = [
				"post" => $post,
				"content_html" => $post->content_html,
				"canonical_url" => $post->canonical_url,
				"translations" => $post->getAlternatesByLang(Project::get()->getLanguages(), true)
			];
			return module_view($view_name, $data);
		}
	

		/**
		 * Stores the files uploaded by the form of a post in the tmp disk. The permission is checked by the route.
		 *
		 * @return array{files: array, errors: array<string>}
		 */
		public function admin_upload_files(ServerRequest $request) {
			return new \App\Modules\Files\Files()->upload($request);
		}

		/**
		 * Uploads files to the tmp disk authorized by a single use ticket ("ticket") instead of the session,
		 * for who has no session: the Mcp tool "files_upload".
		 *
		 * @return array{files: array, errors: array<string>}
		 */
		public function upload_files_with_ticket(ServerRequest $request) {
			$user_id = \App\Modules\Files\UploadTicket::consume((string)$request->input("ticket", ""));
			$user = $user_id === null ? null : \App\Modules\Users\User::find($user_id);
			//the permission can have been removed after the ticket was given
			abort_if($user === null || !$user->can("admin.access") || !$user->can("posts.admin.files.upload"), 403);
			//for the rest of the request this is the logged user
			\App\Modules\Users\Auth::$user = $user;
			return new \App\Modules\Files\Files()->upload($request);
		}
	}
