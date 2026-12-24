<?php
	return [
		/**
		 * Public routes of the posts. When false only the admin is available
		 */
		"public_pages" => false,

		/**
		 * View of the pages, and of the articles
		 */
		"page_view" => "Posts::page",
		"article_view" => "Posts::article",

		/**
		 * Most posts a MCP tool returns in a list
		 */
		"mcp_max_results" => 100
	];
