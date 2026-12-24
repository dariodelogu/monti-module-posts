<?php
	router()->group("/admin", function($g) {
		router()->group("/posts", function($g) {
			$g->get("/", "Posts@admin_index")->name("posts.admin.index")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.show");
			$g->get("/index-data", "Posts@admin_index_data")->name("posts.admin.index_data")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.show");

			$g->get("/new/{content_type:html|markdown}", "Posts@admin_new")->name("posts.admin.new")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.create");
			$g->post("/new/{content_type:html|markdown}", "Posts@admin_store")->name("posts.admin.store")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.create");

			$g->get("/edit/{id:[0-9]+}", "Posts@admin_edit")->name("posts.admin.edit")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.edit");
			$g->patch("/update/{id:[0-9]+}", "Posts@admin_update")->name("posts.admin.update")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.edit");

			$g->post("/delete/{id:[0-9]+}", "Posts@admin_delete")->name("posts.admin.delete")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.delete");
			$g->get("/search", function(\App\System\Http\ServerRequest $request) {
				abort_if(!$request->filled("q"), 400);
				$term = "%" . $request->input("q") . "%";
				$data = \App\Modules\Posts\Post::whereLike("title", $term);

				$exclude = array_map("intval", $request->input("exclude", []));
				if(!empty($exclude)) {
					$data->whereNotIn("id", $exclude);
				}

				$lang = (string)$request->input("filterLang", "");
				if(!empty($lang)) {
					$data->where("language", $lang);
				}
				
				$results = $data->get()
				->map(function($post) {
					return [
						"id" => $post->id,
						"text" => $post->title,
						"slug" => $post->current_slug
					];
				});
				return ["results" => $results];
			})->name("posts.admin.search")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.show");
		});

		//files of the admin form
		router()->group("/files", function($g) {
			$g->post("/upload", "Posts@admin_upload_files")->name("posts.admin.files.upload")
				->middleware(\App\Modules\RolesAndPermissions\Middlewares\Can::class, "posts.admin.files.upload");
		});
	})
	->namespace("\App\Modules\Posts")
	->middleware(\App\Modules\Users\Middlewares\IsLogged::class)
	->middleware(\App\Modules\Admin\Middlewares\AdminMiddleware::class);

	//upload without a session, with a single use ticket
	router()->post("/files/upload-with-ticket", "\App\Modules\Posts\Posts@upload_files_with_ticket")->name("posts.files.upload_with_ticket")->withoutLanguage();
