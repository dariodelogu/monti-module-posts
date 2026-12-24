<?php
	include(__DIR__ . "/meta.php");
	$this->parent(view("html"));
?>

<?php $this->start_section("body") ?>
	<main class="container py-5">
		<article>
			<header class="mb-4">
				<h1><?= htmlspecialchars($post->title) ?></h1>
				<?php if(!empty($post->subtitle)): ?>
					<p class="lead"><?= htmlspecialchars($post->subtitle) ?></p>
				<?php endif; ?>
				<?php //machine readable dates, read by search engines and generative engines ?>
				<?php if($post->type === "post"): ?>
					<p class="text-muted small">
						<time datetime="<?= $post->published_time->toAtomString() ?>"><?= $post->published_time->format("d/m/Y") ?></time>
						<?php if($post->modified_time->format("Y-m-d") !== $post->published_time->format("Y-m-d")): ?>
							<span>-</span>
							<time datetime="<?= $post->modified_time->toAtomString() ?>"><?= __("Updated") ?> <?= $post->modified_time->format("d/m/Y") ?></time>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</header>
			<?= $content_html ?>
		</article>
	</main>
<?php $this->stop_section() ?>
