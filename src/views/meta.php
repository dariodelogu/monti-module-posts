<?php
	//head of a post page, shared by the default views
	$document = \Document::get();
	$project_name = \Project::get()->name;
	$description = $post->computed_seo_description;
	//the cover, or the generic image of the site
	$image_path = $post->cover_image?->url;
	if($image_path === null && file_exists(public_path("src/img/open-graph.jpg"))) {
		$image_path = "/src/img/open-graph.jpg";
	}
	$image_url = $image_path ? \App\System\Domain::getOrigin() . $image_path : null;
	$is_article = $post->type === "post";

	//title, canonical and robots
	$document->title = $post->computed_seo_title;
	$document->canonical = $canonical_url;
	$document->setMetaTag("robots", [
		"name" => "robots",
		"content" => "index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1"
	]);
	//description, Open Graph and Twitter Card
	if($description !== "") {
		$document->setMetaTag("description", [
			"name" => "description",
			"content" => $description
		]);
		$document->setMetaTag("og:description", [
			"property" => "og:description",
			"content" => $description
		]);
		$document->setMetaTag("twitter:description", [
			"name" => "twitter:description",
			"content" => $description
		]);
	}
	$document->setMetaTag("og:type", [
		"property" => "og:type",
		"content" => $is_article ? "article" : "website"
	]);
	$document->setMetaTag("og:title", [
		"property" => "og:title",
		"content" => $post->computed_seo_title
	]);
	$document->setMetaTag("og:url", [
		"property" => "og:url",
		"content" => $canonical_url
	]);
	$document->setMetaTag("og:site_name", [
		"property" => "og:site_name",
		"content" => $project_name
	]);
	//locale of the post and of its translations
	$document->setMetaTag("og:locale", [
		"property" => "og:locale",
		"content" => \App\System\Translation\Language::getLocale($post->language)
	]);
	foreach($translations as $language => $translation) {
		if($language !== $post->language) {
			$document->setMetaTag("og:locale:alternate:" . $language, [
				"property" => "og:locale:alternate",
				"content" => \App\System\Translation\Language::getLocale($language)
			]);
		}
	}
	$document->setMetaTag("twitter:card", [
		"name" => "twitter:card",
		"content" => $image_url ? "summary_large_image" : "summary"
	]);
	$document->setMetaTag("twitter:title", [
		"name" => "twitter:title",
		"content" => $post->computed_seo_title
	]);
	if($image_url) {
		$document->setMetaTag("og:image", [
			"property" => "og:image",
			"content" => $image_url
		]);
		$document->setMetaTag("twitter:image", [
			"name" => "twitter:image",
			"content" => $image_url
		]);
	}
	//dates of the article
	if($is_article) {
		$document->setMetaTag("article:published_time", [
			"property" => "article:published_time",
			"content" => $post->published_time->toAtomString()
		]);
		$document->setMetaTag("article:modified_time", [
			"property" => "article:modified_time",
			"content" => $post->modified_time->toAtomString()
		]);
	}
	//hreflang of every translation and x-default on the default language
	if(count($translations) > 1) {
		foreach($translations as $language => $translation) {
			$document->appendLink([
				"rel" => "alternate",
				"hreflang" => $language,
				"href" => \Domain::getOrigin() . $translation->getUrlPath()
			]);
		}
		$default_language = \Project::get()->getDefaultLanguage();
		if(isset($translations[$default_language])) {
			$document->appendLink([
				"rel" => "alternate",
				"hreflang" => "x-default",
				"href" => \Domain::getOrigin() . $translations[$default_language]->getUrlPath()
			]);
		}
	}
	//structured data
	$document->appendInlineScript(
		$post->json_ld_text,
		["type" => "application/ld+json"],
		["id" => "post-json-ld"]
	);
