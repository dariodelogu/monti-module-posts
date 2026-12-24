<?php
	namespace App\Modules\Posts;

	class Post extends \App\System\MVC\Model {

		use \Illuminate\Database\Eloquent\SoftDeletes;
		use \App\Modules\Files\HasFiles;

		/** 30 days. */
		private const CONTENT_ANALYSIS_TTL = 2592000;

		/** 160 is the target, 10 more are tolerated. */
		private const SEO_DESCRIPTION_MAX_LENGTH = 170;

		private const QUESTIONS_MAX_COUNT = 50;

		/** Path set by a module that serves the post elsewhere. Not saved. */
		public ?string $custom_url_path = null;

		/**
		 * @var        array  Content analysis already read in this request, by cache key
		 */
		private array $content_analysis_by_key = [];

		protected $casts = [
			"publication_time" => "datetime",
			"is_draft" => "boolean",
			"exclude_from_sitemap" => "boolean",
			"hidden" => "boolean",
		];

		/**
		 * The private files of a post are read by every logged user.
		 */
		public function canReadPrivateFile(\App\Modules\Files\File $file): bool {
			return \Auth::isLogged();
		}

		public function getCurrentSlugAttribute(): ?string {
			return $this->slugs->last()?->title;
		}

		/** From the root to the direct parent. */
		public function getAncestorsAttribute(): \Illuminate\Support\Collection {
			$ancestors = collect();
			$parent = $this->parent;
			$loop = 0;
			$max_loops = 20;
			//stops on loops too
			while($parent !== null && !$ancestors->contains("id", $parent->id) && $loop < $max_loops) {
				$ancestors->prepend($parent);
				$parent = $parent->parent;
				$loop++;
			}
			return $ancestors;
		}

		/**
		 * "custom_url_path" if set.
		 * @return     string
		 */
		public function getUrlPath(): string {
			return $this->custom_url_path ?? \App\System\Translation\Language::localizePath("/" . $this->current_slug, $this->language);
		}

		/** Not a draft, not hidden and not scheduled in the future. */
		public function getIsAvailableAttribute(): bool {
			//$this->hidden is the Eloquent property, not the column
			if($this->is_draft || $this->getAttribute("hidden")) {
				return false;
			}
			return $this->publication_time === null || $this->publication_time->lte(\Carbon\Carbon::now());
		}

		/** Available, with a slug and in an active language. */
		public function getIsVisibleAttribute(): bool {
			return $this->is_available
				&& $this->current_slug !== null
				&& \App\System\Project::get()->hasLanguage($this->language);
		}

		/** The subtitle, else the first paragraph as plain text. Placeholders are not resolved. */
		public function getComputedSubtitleAttribute(): string {
			$subtitle = trim(strip_tags($this->subtitle ?? ""));
			if($subtitle !== "") {
				return $subtitle;
			}
			$content_html = $this->content ?? "";
			if($this->content_type === "markdown") {
				$content_html = ContentPolicy::renderMarkdown($content_html);
			}
			if(!preg_match("/<p[^>]*>(.*?)<\/p>/s", $content_html, $paragraph_match)) {
				return "";
			}
			$paragraph = html_entity_decode(strip_tags($paragraph_match[1]));
			return trim(preg_replace("/\s+/", " ", $paragraph));
		}

		/** Content as HTML, placeholders not resolved. */
		public function getContentHtmlAttribute(): string {
			if($this->content_type !== "markdown") {
				return $this->content ?? "";
			}
			return ContentPolicy::renderMarkdown($this->content ?? "");
		}

		/** Null when visitors can't see the post. Listeners of posts.onResolvePublicPath can move it elsewhere. */
		public function getPublicPathAttribute(): ?string {
			if(!config("posts.public_pages", false) || !$this->is_visible) {
				return null;
			}
			$resolution = new \stdClass();
			$resolution->path = $this->getUrlPath();
			\App\System\Events\Manager::getEvent("posts.onResolvePublicPath")->dispatch($this, $resolution);
			return $resolution->path;
		}

		/**
		 * @return     string  Absolute URL
		 */
		public function getCanonicalUrlAttribute(): string {
			return \App\System\Domain::getOrigin() . $this->getUrlPath();
		}

		/**
		 * SEO title, else title.
		 * @return     string
		 */
		public function getComputedSeoTitleAttribute(): string {
			return $this->seo_title ?: $this->title;
		}

		/** SEO description or subtitle, cut at the last word within 170 characters. */
		public function getComputedSeoDescriptionAttribute(): string {
			if(!empty($this->seo_description)) {
				return $this->seo_description;
			}
			$summary = $this->computed_subtitle;
			if(mb_strlen($summary) <= self::SEO_DESCRIPTION_MAX_LENGTH) {
				return $summary;
			}
			$cut_summary = mb_substr($summary, 0, self::SEO_DESCRIPTION_MAX_LENGTH);
			//drop the last word if it was cut in half
			if(mb_substr($summary, mb_strlen($cut_summary), 1) !== " ") {
				$cut_summary = mb_substr($cut_summary, 0, (int)mb_strrpos($cut_summary, " "));
			}
			return rtrim($cut_summary, " ,;:.-") . "...";
		}

		/** h2-h4 headings that are not questions, 10 at most. */
		public function getKeywordsAttribute(): array {
			return $this->getContentAnalysis()["keywords"];
		}

		public function getCoverImageAttribute(): ?\App\Modules\Files\File {
			return $this->files->first(fn(\App\Modules\Files\File $file) => $file->id === $this->cover_file_id && $file->is_image);
		}

		/**
		 * Publication date, else creation date.
		 * @return     \Carbon\Carbon
		 */
		public function getPublishedTimeAttribute(): \Carbon\Carbon {
			return \Carbon\Carbon::parse($this->publication_time ?? $this->created_at);
		}

		/** Never before the publication: a post can be scheduled after its last edit. */
		public function getModifiedTimeAttribute(): \Carbon\Carbon {
			return \Carbon\Carbon::parse($this->updated_at)->max($this->published_time);
		}

		/**
		 * schema.org graph with page, breadcrumbs and FAQ.
		 * @return     array
		 */
		public function getJsonLdAttribute(): array {
			//an invisible parent has no page to link
			$breadcrumb_pages = $this->ancestors
				->filter(fn(Post $ancestor) => $ancestor->is_visible)
				->push($this)
				->values();
			$breadcrumbs = [
				[
					"@type" => "ListItem",
					"position" => 1,
					"name" => \App\System\Project::get()->name,
					"item" => \App\System\Domain::getOrigin() . \App\System\Translation\Language::localizePath("/", $this->language)
				]
			];
			foreach($breadcrumb_pages as $index => $breadcrumb_page) {
				$breadcrumbs[] = [
					"@type" => "ListItem",
					"position" => $index + 2,
					"name" => $breadcrumb_page->title,
					"item" => $breadcrumb_page->canonical_url
				];
			}
			$graph = [
				$this->buildPageJsonLd(),
				[
					"@type" => "BreadcrumbList",
					"itemListElement" => $breadcrumbs
				]
			];
			$questions = $this->getContentAnalysis()["questions"];
			if(!empty($questions)) {
				$graph[] = [
					"@type" => "FAQPage",
					"mainEntity" => array_map(fn($question) => [
						"@type" => "Question",
						"name" => $question["question"],
						"acceptedAnswer" => [
							"@type" => "Answer",
							"text" => $question["answer"]
						]
					], $questions)
				];
			}
			return [
				"@context" => "https://schema.org",
				"@graph" => $graph
			];
		}

		/** Safe inside a script tag. */
		public function getJsonLdTextAttribute(): string {
			return json_encode($this->json_ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
		}

		/**
		 * "BlogPosting" for posts, "WebPage" for pages.
		 * @return     array
		 */
		private function buildPageJsonLd(): array {
			$is_article = $this->type === "post";
			$project_name = \App\System\Project::get()->name;
			$origin = \App\System\Domain::getOrigin();
			$publisher = [
				"@type" => "Organization",
				"name" => $project_name,
				"url" => $origin
			];
			$data = [
				"@type" => $is_article ? "BlogPosting" : "WebPage",
				"@id" => $this->canonical_url . "#webpage",
				"url" => $this->canonical_url,
				"mainEntityOfPage" => $this->canonical_url,
				"name" => $this->computed_seo_title,
				//Google reads the first 110 characters of the headline
				"headline" => mb_substr($this->title, 0, 110),
				"description" => $this->computed_seo_description,
				"inLanguage" => $this->language,
				"datePublished" => $this->published_time->toAtomString(),
				"dateModified" => $this->modified_time->toAtomString(),
				"publisher" => $publisher,
				"isPartOf" => [
					"@type" => "WebSite",
					"name" => $project_name,
					"url" => $origin
				]
			];
			if($is_article) {
				//the editor's username is not public
				$data["author"] = $publisher;
				$data["wordCount"] = $this->getContentAnalysis()["word_count"];
			}
			if($this->cover_image !== null) {
				$data["image"] = \App\System\Domain::getOrigin() . $this->cover_image->url;
			}
			$data["keywords"] = implode(", ", $this->keywords);
			return array_filter($data, fn($value) => $value !== "" && $value !== null);
		}

		/**
		 * Read from the cache, parsed on a miss.
		 * 
		 * @return array{keywords: array<string>, questions: array<array{question: string, answer: string}>, word_count: int}
		 */
		private function getContentAnalysis(): array {
			//an unsaved post is never cached
			$is_saved = $this->exists && $this->updated_at !== null;
			$cache_key = $is_saved ? $this->getContentAnalysisCacheKey() : "unsaved." . md5($this->content_type . $this->content);
			if(isset($this->content_analysis_by_key[$cache_key])) {
				return $this->content_analysis_by_key[$cache_key];
			}
			if(!$is_saved) {
				return $this->content_analysis_by_key[$cache_key] = $this->analyzeContent();
			}
			try {
				$content_analysis = \App\System\Cache::get($cache_key);
			}
			catch(\Throwable $cache_error) {
				//the page works without the cache
				$content_analysis = null;
			}
			//an invalid entry is parsed again
			$is_valid = is_array($content_analysis)
				&& is_array($content_analysis["keywords"] ?? null)
				&& is_array($content_analysis["questions"] ?? null)
				&& is_int($content_analysis["word_count"] ?? null);
			return $is_valid ? $this->content_analysis_by_key[$cache_key] = $content_analysis : $this->refreshContentAnalysis();
		}

		/** Call it after saving. Run cache:clear when the analysis code changes. */
		public function refreshContentAnalysis(): array {
			$content_analysis = $this->analyzeContent();
			$cache_key = $this->getContentAnalysisCacheKey();
			if(!$this->exists || $this->updated_at === null) {
				return $content_analysis;
			}
			$this->content_analysis_by_key[$cache_key] = $content_analysis;
			try {
				\App\System\Cache::set($cache_key, $content_analysis, self::CONTENT_ANALYSIS_TTL);
			}
			catch(\Throwable $cache_error) {
				//the page works without the cache
			}
			return $content_analysis;
		}

		private function getContentAnalysisCacheKey(): string {
			return "posts.content_analysis." . md5($this->id . "|" . $this->updated_at);
		}

		/**
		 * Extracts keywords, questions with their answers and word count from the content.
		 *
		 *
		 * @return     array{keywords:  array<string>, questions: array<array{question: string, answer: string}>, word_count: int}
		 */
		private function analyzeContent(): array {
			//makes loadHTML read UTF-8
			$content_dom = new \DOMDocument();
			$previous_error_mode = libxml_use_internal_errors(true);
			$content_dom->loadHTML("<?xml encoding=\"utf-8\"?><body>" . $this->content_html . "</body>");
			libxml_clear_errors();
			libxml_use_internal_errors($previous_error_mode);
			$keywords = [];
			$questions = [];
			foreach((new \DOMXPath($content_dom))->query("//h2|//h3|//h4") as $heading) {
				$heading_text = $this->normalizeNodeText($heading);
				if($heading_text === "") {
					continue;
				}
				if(!str_ends_with($heading_text, "?")) {
					//too long for a keyword: a sentence or a malformed tag
					if(mb_strlen($heading_text) <= 80) {
						$keywords[] = $heading_text;
					}
					continue;
				}
				$answer_text = $this->getAnswerText($heading);
				if($answer_text !== "") {
					$questions[] = [
						"question" => $heading_text,
						"answer" => $answer_text
					];
				}
			}
			return [
				"keywords" => array_slice(array_values(array_unique($keywords)), 0, 10),
				"questions" => array_slice($questions, 0, self::QUESTIONS_MAX_COUNT),
				"word_count" => str_word_count(strip_tags($this->content_html), 0, "àèéìòùÀÈÉÌÒÙäöüßÄÖÜçñ")
			];
		}

		/** Text between a question and the next heading. */
		private function getAnswerText(\DOMNode $question_heading): string {
			$heading_tag_names = ["h1", "h2", "h3", "h4", "h5", "h6"];
			$answer_parts = [];
			$sibling = $question_heading->nextSibling;
			$loop = 0;
			$max_loops = 200;
			while($sibling !== null && !($sibling instanceof \DOMElement && in_array($sibling->tagName, $heading_tag_names)) && $loop < $max_loops) {
				$sibling_text = $this->normalizeNodeText($sibling);
				if($sibling_text !== "") {
					$answer_parts[] = $sibling_text;
				}
				$sibling = $sibling->nextSibling;
				$loop++;
			}
			return implode(" ", $answer_parts);
		}

		private function normalizeNodeText(\DOMNode $node): string {
			return trim(preg_replace("/\s+/u", " ", $node->textContent));
		}

		/**
		 * @return     \Illuminate\Database\Eloquent\Relations\HasMany
		 */
		public function slugs() {
			return $this->hasMany(\App\Modules\Slugs\Slug::class, "model_id")
			->where("slugs.model_type", "\\" . \App\Modules\Posts\Post::class)
			->orderBy("slugs.created_at", "asc");
		}

		/**
		 * @return     \Illuminate\Database\Eloquent\Relations\BelongsTo
		 */
		public function parent() {
			return $this->belongsTo(\App\Modules\Posts\Post::class, "parent_id");
		}

		/**
		 * @return     \Illuminate\Database\Eloquent\Relations\HasMany
		 */
		public function children() {
			return $this->hasMany(\App\Modules\Posts\Post::class, "parent_id")
			->orderBy("posts.order_index", "asc")
			->orderBy("posts.id", "asc");
		}

		/**
		 * Descendants in their order, each followed by its children.
		 * The closure is called on every child, followed by the additional arguments given here.
		 */
		public function getDescendants(?\Closure $on_child = null, mixed ...$arguments): \Illuminate\Support\Collection {
			return $this->sortDescendants($this->id, $this->loadChildrenByParentId(), $on_child, $arguments);
		}

		/** The whole tree with one query per level. */
		private function loadChildrenByParentId(): array {
			$children_by_parent_id = [];
			$parent_ids = [$this->id];
			//stops on loops
			$loaded_ids = [$this->id];
			while(!empty($parent_ids)) {
				$level = self::with("slugs")
					->whereIn("parent_id", $parent_ids)
					->whereNotIn("id", $loaded_ids)
					->orderBy("posts.order_index", "asc")
					->orderBy("posts.id", "asc")
					->get();
				foreach($level->groupBy("parent_id") as $parent_id => $children) {
					$children_by_parent_id[$parent_id] = $children;
				}
				$parent_ids = $level->pluck("id")->all();
				$loaded_ids = array_merge($loaded_ids, $parent_ids);
			}
			return $children_by_parent_id;
		}

		/**
		 * Flattens the tree, each child followed by its descendants.
		 * @param      int  $parent_id  Root of the branch
		 * @param      array  $children_by_parent_id  Children grouped by parent id
		 * @param      \Closure|null  $on_child  Called on every child
		 * @param      array  $arguments  Additional arguments of the closure
		 * @return     \Illuminate\Support\Collection
		 */
		private function sortDescendants(int $parent_id, array $children_by_parent_id, ?\Closure $on_child, array $arguments): \Illuminate\Support\Collection {
			$descendants = collect();
			foreach($children_by_parent_id[$parent_id] ?? [] as $child) {
				if($on_child) {
					$on_child($child, ...$arguments);
				}
				$descendants->push($child);
				$descendants = $descendants->concat($this->sortDescendants($child->id, $children_by_parent_id, $on_child, $arguments));
			}
			return $descendants;
		}

		/**
		 * Same "multilang_model_key", itself excluded.
		 * @return     \Illuminate\Database\Eloquent\Relations\HasMany
		 */
		public function alternates() {
			return $this->hasMany(\App\Modules\Posts\Post::class, "multilang_model_key", "multilang_model_key")->where("id", "!=", $this->id);
		}

		/** Visible alternates keyed by language. */
		public function getAlternatesByLang(string|array $languages, bool $include_self = false): \Illuminate\Support\Collection {
			$posts = $this->alternates->filter(fn(Post $alternate) => $alternate->is_visible);
			if($include_self) {
				//first, so it wins over an alternate in its language
				$posts = collect([$this])->concat($posts);
			}
			return $posts
				->whereIn("language", (array)$languages)
				->unique("language")
				->keyBy("language");
		}

		/**
		 * @return     array  Type => label
		 */
		public static function availableTypes() {
			return [
				"page" => __("Page"),
				"post" => __("Post"),
			];
		}
	}