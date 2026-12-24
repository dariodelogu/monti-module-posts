<?php
	namespace App\Modules\Posts;

	use App\Modules\Files\File;
	use App\Modules\Mcp\ToolException;
	use App\Modules\Mcp\ToolRegistry;
	use App\System\Http\ServerRequest;

	class McpTools {

		public static function register(ToolRegistry $registry): void {
			$registry->add([
				"name" => "files_upload",
				"description" => "Get a single use link to upload local files, then run the returned curl command. The upload gives the id of each file: attach it with the tool of the record that will use it (for a post: posts_update, file_ids). A file attached to nothing is temporary.",
				"permission" => "posts.admin.files.upload",
				"input_schema" => [
					"type" => "object",
					"properties" => (object)[]
				],
				"handler" => [
					self::class,
					"createFileUpload"
				]
			]);
			$registry->add([
				"name" => "posts_list",
				"description" => "List the posts and pages of the site, the last updated first. The content is not included: use posts_get.",
				"permission" => "posts.show",
				"input_schema" => [
					"type" => "object",
					"properties" => [
						"search" => [
							"type" => "string",
							"description" => "Text contained in the title"
						],
						"language" => [
							"type" => "string",
							"description" => "Language code, for example it or en"
						],
						"type" => [
							"type" => "string",
							"enum" => array_keys(Post::availableTypes())
						]
					]
				],
				"handler" => [
					self::class,
					"list"
				]
			]);
			$registry->add([
				"name" => "posts_get",
				"description" => "Read a post or page with its content and all its fields.",
				"permission" => "posts.show",
				"input_schema" => [
					"type" => "object",
					"properties" => [
						"id" => [
							"type" => "integer"
						]
					],
					"required" => [
						"id"
					]
				],
				"handler" => [
					self::class,
					"get"
				]
			]);
			$field_properties = self::describeFields();
			$registry->add([
				"name" => "posts_create",
				"description" => "Create a post or page. It is always a draft: use posts_set_status to publish it.",
				"permission" => "posts.create",
				"input_schema" => [
					"type" => "object",
					"properties" => array_merge($field_properties, [
						"content_type" => [
							"type" => "string",
							"enum" => [
								"html",
								"markdown"
							],
							"description" => "Format of the content, html if omitted. It can't be changed later."
						]
					]),
					"required" => [
						"title",
						"content"
					]
				],
				"handler" => [
					self::class,
					"create"
				]
			]);
			$registry->add([
				"name" => "posts_update",
				"description" => "Change a post or page. Only the given fields change; an empty value clears an optional field. Changes to a published post are immediately public.",
				"permission" => "posts.edit",
				"input_schema" => [
					"type" => "object",
					"properties" => array_merge([
						"id" => [
							"type" => "integer"
						]
					], $field_properties),
					"required" => [
						"id"
					]
				],
				"handler" => [
					self::class,
					"update"
				]
			]);
			$registry->add([
				"name" => "posts_set_status",
				"description" => "Publish a post or turn it back into a draft.",
				"permission" => "posts.edit",
				"input_schema" => [
					"type" => "object",
					"properties" => [
						"id" => [
							"type" => "integer"
						],
						"status" => [
							"type" => "string",
							"enum" => [
								"published",
								"draft"
							]
						]
					],
					"required" => [
						"id",
						"status"
					]
				],
				"handler" => [
					self::class,
					"setStatus"
				]
			]);
		}

		/**
		 * @return     array  Field name => schema
		 */
		private static function describeBaseFields(): array {
			return [
				"title" => [
					"type" => "string",
					"maxLength" => 100
				],
				"subtitle" => [
					"type" => "string",
					"maxLength" => 255
				],
				"content" => [
					"type" => "string"
				],
				"type" => [
					"type" => "string",
					"enum" => array_keys(Post::availableTypes())
				],
				"language" => [
					"type" => "string",
					"enum" => array_values(\App\System\Project::get()->getLanguages())
				],
				"slug" => [
					"type" => "string",
					"description" => "Last part of the address, without the one of the parent"
				],
				"parent_id" => [
					"type" => "integer",
					"description" => "Parent in the same language, 0 for none"
				],
				"seo_title" => [
					"type" => "string",
					"maxLength" => 100
				],
				"seo_description" => [
					"type" => "string",
					"maxLength" => 255
				],
				"publish_date" => [
					"type" => "string",
					"description" => "Format Y-m-d H:i. A future date schedules the publication."
				],
				"file_ids" => [
					"type" => "array",
					"items" => [
						"type" => "integer"
					],
					"description" => "All the attachments, in order: new uploads and the ones to keep. An attachment left out is removed."
				],
				"cover_file_id" => [
					"type" => "integer",
					"description" => "Cover image, one of the attachments, 0 for none"
				],
				"hidden" => [
					"type" => "boolean",
					"description" => "No public page: it can still be a parent page"
				],
				"exclude_from_sitemap" => [
					"type" => "boolean"
				],
				"child_ids" => [
					"type" => "array",
					"items" => [
						"type" => "integer"
					],
					"description" => "All the child pages, in order. A child left out is detached."
				],
				"translation_ids" => [
					"type" => "array",
					"items" => [
						"type" => "integer"
					],
					"description" => "Ids of the same post in the other languages, all of them"
				]
			];
		}

		/**
		 * Fields added by the project on "posts.onDescribeFields": $fields->properties[name] = JSON Schema.
		 * The name is the one of the column and of the form field.
		 */
		private static function describeCustomFields(): array {
			$fields = new \stdClass();
			$fields->properties = [];
			\App\System\Events\Manager::getEvent("posts.onDescribeFields")->dispatch($fields);
			return $fields->properties;
		}

		/**
		 * @return     array  Field name => schema
		 */
		private static function describeFields(): array {
			return array_merge(self::describeBaseFields(), self::describeCustomFields());
		}

		/**
		 * @param      array  $arguments  Optional "search", "language" and "type"
		 * @return     array  Posts without content
		 * @throws     ToolException  If an argument is not a string
		 */
		public static function list(array $arguments): array {
			$query = Post::orderByDesc("updated_at")->limit((int)config("posts.mcp_max_results", 100));
			foreach([
				"search",
				"language",
				"type"
			] as $name) {
				if(isset($arguments[$name]) && !is_string($arguments[$name])) {
					throw new ToolException("Invalid or missing fields: " . $name);
				}
			}
			if(!empty($arguments["search"])) {
				$query->whereLike("title", "%" . $arguments["search"] . "%");
			}
			if(!empty($arguments["language"])) {
				$query->where("language", $arguments["language"]);
			}
			if(!empty($arguments["type"])) {
				$query->where("type", $arguments["type"]);
			}
			return $query->get()
				->map(fn(Post $post) => [
					"id" => $post->id,
					"title" => $post->title,
					"type" => $post->type,
					"language" => $post->language,
					"is_draft" => $post->is_draft,
					"parent_id" => $post->parent_id,
					"slug" => $post->current_slug,
					"updated_at" => (string)$post->updated_at
				])
				->all();
		}

		/**
		 * @param      array  $arguments  "id" of the post
		 * @return     array  All the attributes, translations, files, slug and public path
		 * @throws     ToolException  If the post does not exist
		 */
		public static function get(array $arguments): array {
			$post = self::findPost($arguments);
			$data = $post->attributesToArray();
			$data["translation_ids"] = $post->alternates->pluck("id")->all();
			$data["files"] = $post->files->map(fn($file) => [
				"id" => $file->id,
				"name" => $file->name,
				"url" => $file->url,
				"is_image" => $file->is_image
			])->all();
			$data["slug"] = $post->current_slug;
			$data["public_path"] = $post->public_path;
			return $data;
		}

		/**
		 * The post is always a draft.
		 * @param      array  $arguments  Post fields, "title" and "content" are required
		 * @return     array  Created post
		 * @throws     ToolException  If the data is not valid or the saving fails
		 */
		public static function create(array $arguments): array {
			$content_type = ($arguments["content_type"] ?? "html") === "markdown" ? "markdown" : "html";
			unset($arguments["content_type"]);
			$form_data = [
				"post_type" => "post",
				"post_language" => \App\System\Project::get()->getDefaultLanguage(),
				"post_slug" => is_string($arguments["title"] ?? null) ? $arguments["title"] : "",
				"post_is_draft" => 1
			];
			$form_data = array_merge($form_data, self::toFormData($arguments));
			$form_data = self::removeUnchecked($form_data);
			self::checkFiles($form_data, null);

			$posts = new Posts();
			$request = self::validatedRequest($posts, $form_data, null);
			self::checkContent($content_type, $request);
			$post = $posts->createPost($request, $content_type);
			if($post === null) {
				throw new ToolException("The post could not be saved");
			}
			return self::summarize($post);
		}

		/**
		 * Only the given fields change.
		 * @param      array  $arguments  "id" and the fields to change
		 * @return     array  Updated post
		 * @throws     ToolException  If the data is not valid or the saving fails
		 */
		public static function update(array $arguments): array {
			$post = self::findPost($arguments);
			unset($arguments["id"]);
			//start from the saved values, not to lose the other fields
			$form_data = array_merge(self::currentFormData($post), self::toFormData($arguments));
			$form_data = self::removeUnchecked($form_data);
			//only an asked cover is checked
			if(isset($arguments["file_ids"]) || isset($arguments["cover_file_id"])) {
				self::checkFiles($form_data, $post, isset($arguments["cover_file_id"]));
			}

			$posts = new Posts();
			$request = self::validatedRequest($posts, $form_data, $post);
			self::checkContent($post->content_type, $request);
			if(!$posts->savePost($post, $request)) {
				throw new ToolException("The post could not be saved");
			}
			return self::summarize($post);
		}

		/**
		 * @param      array  $arguments  "id" and "status": "published" or "draft"
		 * @return     array  Updated post
		 * @throws     ToolException  If the post does not exist or the status is not valid
		 */
		public static function setStatus(array $arguments): array {
			$post = self::findPost($arguments);
			$status = $arguments["status"] ?? "";
			if(!in_array($status, [
				"published",
				"draft"
			], true)) {
				throw new ToolException("The status must be published or draft");
			}
			$post->is_draft = $status === "draft";
			$post->save();
			$post->refreshContentAnalysis();
			return self::summarize($post);
		}

		/**
		 * @param      array  $arguments  Tool arguments
		 * @return     Post
		 * @throws     ToolException  If the post does not exist
		 */
		private static function findPost(array $arguments): Post {
			$post = Post::find((int)($arguments["id"] ?? 0));
			if($post === null) {
				throw new ToolException("Post not found");
			}
			return $post;
		}

		/**
		 * Converts the arguments into the field names of the admin form.
		 * @param      array  $arguments  Tool arguments
		 * @return     array
		 * @throws     ToolException  If a field is unknown
		 */
		private static function toFormData(array $arguments): array {
			$base_fields = self::describeBaseFields();
			$custom_fields = self::describeCustomFields();
			$form_names = [
				"translation_ids" => "post_alternates",
				"child_ids" => "post_children",
				"file_ids" => "post_files",
				"cover_file_id" => "post_files_main"
			];
			$form_data = [];
			foreach($arguments as $name => $value) {
				if(isset($form_names[$name])) {
					$form_data[$form_names[$name]] = $value;
				}
				else if(isset($base_fields[$name])) {
					$form_data["post_" . $name] = $value;
				}
				else if(isset($custom_fields[$name])) {
					$form_data[$name] = $value;
				}
				else {
					throw new ToolException("Unknown field: " . $name);
				}
			}
			return $form_data;
		}

		/** As in the admin form, an unchecked checkbox is not sent. */
		private static function removeUnchecked(array $form_data): array {
			foreach([
				"post_hidden",
				"post_exclude_from_sitemap"
			] as $name) {
				if(empty($form_data[$name])) {
					unset($form_data[$name]);
				}
			}
			return $form_data;
		}

		private static function checkContent(string $content_type, ServerRequest $request): void {
			if(!ContentPolicy::accepts($content_type, (string)$request->input("post_content"))) {
				throw new ToolException("Your user can't insert HTML in markdown content");
			}
		}

		/** The saving silently skips unusable files: the agent must know why. */
		private static function checkFiles(array $form_data, ?Post $post, bool $check_cover = true): void {
			$file_ids = array_map("intval", (array)($form_data["post_files"] ?? []));
			$files = File::withoutGlobalScope("exclude_tmp")->whereIn("id", $file_ids)->get()->keyBy("id");
			$attached_ids = $post === null ? [] : $post->files->pluck("id")->all();
			foreach($file_ids as $file_id) {
				$file = $files->get($file_id);
				$is_usable = $file !== null && ($file->isOwnUpload() || in_array($file_id, $attached_ids));
				if(!$is_usable) {
					throw new ToolException("File " . $file_id . " can't be attached: only new uploads and files already of this post");
				}
			}
			$cover_file_id = (int)($form_data["post_files_main"] ?? 0);
			if(!$check_cover || $cover_file_id === 0) {
				return;
			}
			if(!$files->get($cover_file_id)?->is_image) {
				throw new ToolException("The cover must be an image among the attachments of the post");
			}
		}

		private static function currentFormData(Post $post): array {
			$current_slug = (string)$post->current_slug;
			$form_data = [
				"post_title" => $post->title,
				"post_subtitle" => $post->subtitle,
				"post_content" => $post->content,
				"post_type" => $post->type,
				"post_language" => $post->language,
				//the parent part of the slug is added again when saving
				"post_slug" => $post->parent_id ? basename($current_slug) : ($current_slug ?: $post->title),
				"post_parent_id" => $post->parent_id,
				//if missing, the children are detached
				"post_children" => $post->children->pluck("id")->all(),
				"post_seo_title" => $post->seo_title,
				"post_seo_description" => $post->seo_description,
				"post_publish_date" => $post->publication_time?->format("Y-m-d H:i"),
				"post_alternates" => $post->alternates->pluck("id")->all(),
				"post_files" => $post->files->pluck("id")->all(),
				"post_files_main" => $post->cover_file_id
			];
			if($post->is_draft) {
				$form_data["post_is_draft"] = 1;
			}
			//checkboxes: sent only when checked
			if($post->exclude_from_sitemap) {
				$form_data["post_exclude_from_sitemap"] = 1;
			}
			if($post->hidden) {
				$form_data["post_hidden"] = 1;
			}
			foreach(array_keys(self::describeCustomFields()) as $name) {
				$form_data[$name] = $post->getAttribute($name);
			}
			return $form_data;
		}

		/** Same checks of the admin form. */
		private static function validatedRequest(Posts $posts, array $form_data, ?Post $post): ServerRequest {
			ServerRequest::$instance = ServerRequest::get()->withQueryParams([])->withParsedBody($form_data);
			$validation = $posts->validatePost(ServerRequest::get());
			if(!$validation->success()) {
				$invalid_fields = preg_replace("/^post_/", "", array_keys($validation->failed()));
				throw new ToolException("Invalid or missing fields: " . implode(", ", $invalid_fields));
			}
			$request = ServerRequest::get();
			if(!$posts->hasValidAlternates($request)) {
				throw new ToolException("Only one translation for every language is allowed, different from the language of the post");
			}
			if(!$posts->hasValidParent($request, $post)) {
				throw new ToolException("The parent must be in the same language of the post and can't be one of its children");
			}
			if(!$posts->hasValidChildren($request, $post)) {
				throw new ToolException("The child pages must be in the same language of the post and can't be one of its parents");
			}
			return $request;
		}

		/**
		 * Reads the post again from the database.
		 * @param      Post  $post  Post
		 * @return     array
		 */
		private static function summarize(Post $post): array {
			$post->refresh();
			return [
				"id" => $post->id,
				"title" => $post->title,
				"language" => $post->language,
				"is_draft" => $post->is_draft,
				"slug" => $post->current_slug,
				"public_path" => $post->public_path,
				"file_ids" => $post->files->pluck("id")->all(),
				"cover_file_id" => $post->cover_file_id
			];
		}

		/**
		 * Returns a single use upload command.
		 * @return     array  "command", "instructions", "expires_in_seconds", "max_file_size_bytes" and "allowed_mime_types"
		 */
		public static function createFileUpload(): array {
			$upload_url = \App\System\Domain::getOrigin() . url("posts.files.upload_with_ticket");
			$ticket = \App\Modules\Files\UploadTicket::create(\Auth::id());
			return [
				"command" => 'curl -sS -F "ticket=' . $ticket . '" -F "files[]=@/path/to/file" "' . $upload_url . '"',
				"instructions" => "Replace /path/to/file. Repeat -F \"files[]=@...\" to upload more files at once. The link works only once.",
				"expires_in_seconds" => \App\Modules\Files\UploadTicket::LIFETIME,
				"max_file_size_bytes" => File::maxSize(),
				"allowed_mime_types" => array_keys(File::allowedMimeTypes())
			];
		}
	}
