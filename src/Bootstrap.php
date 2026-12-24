<?php
	namespace App\Modules\Posts;

	use App\Classes\Sitemap\Sitemap;
	use App\Classes\Sitemap\Url;

    class Bootstrap {

        /**
         * The public route of the posts needs config "posts.public_pages".
         */
        public function init() {
			new Posts()->load_routes();
			\App\System\MVC\View\View::addModuleSourcePath(__DIR__ . "/views", "Posts");
			\App\System\Project::pushModule("Posts", Posts::class);
			//dispatched only by the module Mcp, if the project has it
			\App\System\Events\Manager::getEvent("mcp.onRegisterTools")->addListener(function(\App\Modules\Mcp\ToolRegistry $registry) {
				McpTools::register($registry);
			});
			//the ticket of the file upload takes the place of the CSRF token
			\App\System\Events\Manager::getEvent("system.onBooted")->addListener(function() {
				\App\System\Router\Router::addCSRFException("/files/upload-with-ticket");
			});
			//visible posts and their translations
			\App\System\Events\Manager::getEvent("sitemap.onGenerate")->addListener(function(Sitemap $sitemap) {
				if(!config("posts.public_pages", false)) {
					return;
				}
				$default_language = \App\System\Project::get()->getDefaultLanguage();
				$origin = \App\System\Domain::getOrigin();
				foreach(Post::all() as $post) {
					if($post->exclude_from_sitemap || !$post->is_visible) {
						continue;
					}
					//served elsewhere: the module that owns the page lists it
					if($post->public_path !== $post->getUrlPath()) {
						continue;
					}
					$translations = $post->getAlternatesByLang(\App\System\Project::get()->getLanguages(), true)
						->reject(fn(Post $translation) => $translation->exclude_from_sitemap);
					$url = new Url();
					$url->loc = $origin . $post->getUrlPath();
					$url->lastmod = $post->updated_at;
					$url->changefreq = "yearly";
					$url->priority = "0.5";
					foreach($translations as $language => $translation) {
						$url->addAlternate($language, $origin . $translation->getUrlPath());
					}
					if(isset($translations[$default_language])) {
						$url->addAlternate("x-default", $origin . $translations[$default_language]->getUrlPath());
					}
					$sitemap->addUrl($url);
				}
			});
			//every translation has its own slug
			\App\System\Events\Manager::getEvent("language.onResolveUrl")->addListener(function(\stdClass $resolution) {
				if(!config("posts.public_pages", false)) {
					return;
				}
				$slug = trim($resolution->path, "/");
				$post = Post::whereHas("slugs", fn($query) => $query->where("title", $slug))->first();
				if(!$post?->is_visible) {
					return;
				}
				$translation = $post->getAlternatesByLang($resolution->language, true)->first();
				//without a translation the page isn't found
				if($translation) {
					$resolution->url = $translation->getUrlPath();
				}
			});

			//registered last, as it catches any slug
			\App\System\Events\Manager::getEvent("system.onBooted")->addListener(function() {
				if(!config("posts.public_pages", false)) {
					return;
				}
				router()->get("/{slug:[^.]+}", [
					Posts::class,
					"show"
				]);
			});
        }
    }