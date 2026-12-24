<?php
	namespace App\Modules\Posts;

	use League\CommonMark\Environment\Environment;
	use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
	use League\CommonMark\Extension\Table\TableExtension;
	use League\CommonMark\MarkdownConverter;
	use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
	use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

	/**
	 * Scripts in a post run in the browser of the admins too: they are never saved, whoever the author is.
	 */
	class ContentPolicy {

		/**
		 * The markdown source can't be cleaned without breaking it: it is refused if the sanitizer would
		 * remove an element or an attribute of the HTML it produces.
		 */
		public static function accepts(string $content_type, string $content): bool {
			if($content_type !== "markdown") {
				return true;
			}
			$html = self::renderMarkdown($content, true);
			return self::describeElements($html) === self::describeElements(self::sanitize($html));
		}

		/**
		 * Removes scripts, frames, forms and event attributes from the HTML.
		 */
		public static function clean(string $content_type, string $content): string {
			if($content_type !== "html") {
				return $content;
			}
			return self::sanitize($content);
		}

		private static function sanitize(string $html): string {
			$config = (new HtmlSanitizerConfig())
				->allowSafeElements()
				//its content is not read when the elements are compared
				->dropElement("template")
				->allowRelativeLinks()
				->allowRelativeMedias()
				->allowAttribute("class", "*")
				->allowAttribute("id", "*")
				->allowAttribute("style", "*")
				->withMaxInputLength(-1);
			return (new HtmlSanitizer($config))->sanitize($html);
		}

		/**
		 * The same conversion checks the content and shows it: two different parsers
		 * could read the same source in two ways, and let some HTML pass the check.
		 *
		 * @param      string  $markdown            Markdown source
		 * @param      bool    $allow_unsafe_links  True to keep the unsafe links, so the check can see them
		 * @return     string  HTML, with the raw HTML of the source
		 */
		public static function renderMarkdown(string $markdown, bool $allow_unsafe_links = false): string {
			$config = [
				"html_input" => "allow",
				"allow_unsafe_links" => $allow_unsafe_links,
				"table" => [
					"wrap" => [
						"enabled" => true,
						"tag" => "div",
						"attributes" => [
							"class" => "table-responsive md-table rounded-1"
						]
					]
				]
			];
			$environment = new Environment($config);
			$environment->addExtension(new CommonMarkCoreExtension());
			$environment->addExtension(new TableExtension());
			return (new MarkdownConverter($environment))->convert($markdown)->getContent();
		}

		/**
		 * Every element with the names of its attributes, as a browser reads them.
		 * The values are not compared, because the sanitizer encodes them in its own way.
		 * Web addresses are skipped: they can't run scripts, and the sanitizer removes the ones it can't read,
		 * such as the ones with a placeholder.
		 *
		 * @param      string  $html  Fragment of a page
		 * @return     array   One string for each element
		 */
		private static function describeElements(string $html): array {
			$document = \Dom\HTMLDocument::createFromString("<body>" . $html . "</body>", LIBXML_NOERROR, "UTF-8");
			$descriptions = [];
			foreach($document->getElementsByTagName("*") as $element) {
				$attribute_names = [];
				foreach($element->attributes as $attribute) {
					$is_web_address = in_array($attribute->name, ["href", "src"], true) && preg_match('#^https?://#i', $attribute->value) === 1;
					if(!$is_web_address) {
						$attribute_names[] = $attribute->name;
					}
				}
				sort($attribute_names);
				$descriptions[] = $element->localName . " " . implode(" ", $attribute_names);
			}
			return $descriptions;
		}
	}
