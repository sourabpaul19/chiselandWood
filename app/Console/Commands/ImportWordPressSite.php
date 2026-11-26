<?php

namespace App\Console\Commands;

use App\Models\JobOpening;
use App\Models\Setting;
use App\Models\WebEntry;
use App\Support\WebHtml;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Copies the genuine content of the old WordPress site into the portal's Website section.
 *
 *   php artisan website:import-wp --db=chiselwoodwp --uploads="C:/xampp/htdocs/chiselwood/wp-content/uploads"
 *
 * Safe to run again: entries are matched by their WordPress id and updated, never duplicated.
 * The WordPress site was compromised, so:
 *   - blog posts are NOT imported (they are injected spam / placeholder text);
 *   - every text is cleaned to plain formatting (App\Support\WebHtml) and spam-looking items are skipped;
 *   - every image is re-encoded with GD (anything hidden inside is dropped); PDFs must really be PDFs.
 */
class ImportWordPressSite extends Command
{
    protected $signature = 'website:import-wp {--db=chiselwoodwp : WordPress database} {--prefix=cw_ : table prefix}
        {--uploads= : path to wp-content/uploads} {--host=} {--user=} {--password=} {--dry : show what would be imported}';

    protected $description = 'Import catalogues, ideas, design studio, portfolio, jobs, testimonials and team from the old WordPress site';

    private const SPAM = '/\b(casino|crack|keygen|torrent|repack|activator|viagra|betting|slot|loan|porn|1win|bonus)\b/i';

    private string $p;
    private string $uploads;
    private array $stats = [];

    public function handle(): int
    {
        $this->p = $this->option('prefix');
        $this->uploads = rtrim(str_replace('\\', '/', (string) ($this->option('uploads') ?: 'C:/xampp/htdocs/chiselwood/wp-content/uploads')), '/');
        if (! is_dir($this->uploads)) {
            $this->error("Uploads folder not found: {$this->uploads}");
            return self::FAILURE;
        }
        $base = config('database.connections.mysql');
        config(['database.connections.wp' => array_merge($base, array_filter([
            'database' => $this->option('db'), 'host' => $this->option('host'), 'username' => $this->option('user'), 'password' => $this->option('password'),
        ], fn ($v) => $v !== null))]);

        try {
            DB::connection('wp')->getPdo();
        } catch (\Throwable $e) {
            $this->error('Cannot open the WordPress database: ' . $e->getMessage());
            return self::FAILURE;
        }

        $map = ['our_catalogue' => 'catalogue', 'living_space_idea' => 'idea', 'design_studio' => 'studio', 'projects' => 'project',
            'testimonial' => 'testimonial', 'client_diary' => 'testimonial', 'members' => 'team'];
        foreach ($map as $wpType => $type) {
            foreach ($this->posts($wpType) as $i => $post) {
                $this->importEntry($post, $wpType, $type, $i);
            }
        }
        foreach ($this->posts('jobs') as $i => $post) {
            $this->importJob($post, $i);
        }
        $this->importProducts();
        if (! $this->option('dry')) {
            $this->importBlocks();
        }

        $this->newLine();
        $this->table(['Content', 'Imported / updated', 'Skipped'], collect($this->stats)->map(fn ($s, $k) => [$k, $s['ok'] ?? 0, $s['skip'] ?? 0])->values());
        $this->line('Blog posts were not imported - the old ones are spam or placeholder text. Write new ones in Admin → Website → Blog.');

        return self::SUCCESS;
    }

    private function posts(string $type)
    {
        return DB::connection('wp')->table($this->p . 'posts')->where('post_type', $type)->where('post_status', 'publish')
            ->orderBy('menu_order')->orderBy('ID')->get();
    }

    private function meta(int $id): array
    {
        return DB::connection('wp')->table($this->p . 'postmeta')->where('post_id', $id)->pluck('meta_value', 'meta_key')->all();
    }

    private function count(string $k, string $what): void { $this->stats[$k][$what] = ($this->stats[$k][$what] ?? 0) + 1; }

    private function isSpam(string ...$texts): bool
    {
        return (bool) preg_match(self::SPAM, implode(' ', $texts));
    }

    private function isPlaceholder(?string $html): bool
    {
        return $html !== null && stripos($html, 'lorem ipsum') !== false;
    }

    private function importEntry(object $post, string $wpType, string $type, int $i): void
    {
        $title = html_entity_decode($post->post_title, ENT_QUOTES);
        if ($this->isSpam($title, $post->post_content)) {
            $this->warn("Skipped (looks like spam): {$wpType} #{$post->ID} {$title}");
            $this->count($wpType, 'skip');
            return;
        }
        $m = $this->meta($post->ID);
        $body = $this->isPlaceholder($post->post_content) ? null : $post->post_content;

        // ACF "info_content" repeaters: text blocks (+ images) appended to the body
        $extraImgs = [];
        for ($k = 0; isset($m["info_content_{$k}_content"]) || isset($m["info_content_{$k}_image"]); $k++) {
            $c = $m["info_content_{$k}_content"] ?? null;
            if ($c && ! $this->isPlaceholder($c) && ! $this->isSpam($c)) {
                $body .= "\n" . $c;
            }
            if (! empty($m["info_content_{$k}_image"])) {
                $extraImgs[] = (int) $m["info_content_{$k}_image"];
            }
        }

        $dir = 'website/' . $type;
        $cover = ! empty($m['_thumbnail_id']) ? $this->image((int) $m['_thumbnail_id'], $dir) : null;
        $gallery = [];
        foreach (array_merge($this->ids($m['gallery'] ?? null), $extraImgs) as $aid) {
            if ($g = $this->image($aid, $dir)) {
                $gallery[] = $g;
            }
        }
        $file = ($type === 'catalogue' && ! empty($m['catalouge_file'])) ? $this->pdf((int) $m['catalouge_file'], 'website/catalogue/pdf') : null;

        $category = DB::connection('wp')->table($this->p . 'term_relationships as r')
            ->join($this->p . 'term_taxonomy as t', 't.term_taxonomy_id', '=', 'r.term_taxonomy_id')
            ->join($this->p . 'terms as n', 'n.term_id', '=', 't.term_id')
            ->where('r.object_id', $post->ID)->where('t.taxonomy', 'ctaloggue_category')->value('n.name');

        $data = [
            'title' => $title,
            'slug' => $post->post_name ?: Str::slug($title),
            'category' => $category ? html_entity_decode($category) : null,
            'body' => $body,
            'cover' => $cover,
            'gallery' => array_values(array_unique($gallery)) ?: null,
            'file' => $file,
            // a portfolio project with no text and no photos stays a hidden draft until someone fills it in
            'is_published' => ! ($type === 'project' && ! trim(strip_tags((string) $body)) && ! $gallery),
            'sort' => $post->menu_order ?: $i,
            'published_at' => $post->post_date,
        ];
        if ($wpType === 'testimonial') {
            $data['meta'] = ['name' => $title, 'rating' => 5];
        }
        if ($wpType === 'client_diary') {
            $data['meta'] = ['name' => 'Chisel & Wood client', 'rating' => 5];
        }

        if ($this->option('dry')) {
            $this->line(sprintf('%-12s %-40s cover:%s gallery:%d pdf:%s', $type, Str::limit($title, 38), $cover ? 'y' : '-', count($gallery), $file ? 'y' : '-'));
        } else {
            $e = WebEntry::withTrashed()->firstOrNew(['type' => $type, 'wp_id' => $post->ID]);
            $e->fill($data)->save();
        }
        $this->count($wpType, 'ok');
    }

    private function importJob(object $post, int $i): void
    {
        $title = html_entity_decode($post->post_title, ENT_QUOTES);
        if ($this->isSpam($title, $post->post_content)) {
            $this->count('jobs', 'skip');
            return;
        }
        if (! $this->option('dry')) {
            $j = JobOpening::withTrashed()->firstOrNew(['wp_id' => $post->ID]);
            $j->fill(['title' => $title, 'slug' => $post->post_name ?: Str::slug($title), 'description' => $this->isPlaceholder($post->post_content) ? null : $post->post_content,
                'location' => $j->location ?: 'Kolkata', 'is_open' => true, 'sort' => $i])->save();
        }
        $this->count('jobs', 'ok');
    }

    /** The furniture pages (Sofa, Sofa Tables, SL High Back) were plain pages with a photo gallery - they become "product" entries. */
    private function importProducts(): void
    {
        foreach (['sofa' => 'Sofas', 'sofa-tables' => 'Sofa Tables', 'sl-high-back' => 'SL High Back Chairs'] as $slug => $title) {
            $post = DB::connection('wp')->table($this->p . 'posts')->where('post_type', 'page')->where('post_name', $slug)->first();
            if (! $post) continue;
            $gallery = array_values(array_filter(array_map(fn ($id) => $this->image($id, 'website/product'), $this->ids($this->pm($post->ID, 'gallery')))));
            if (! $this->option('dry')) {
                WebEntry::withTrashed()->firstOrNew(['type' => 'product', 'wp_id' => $post->ID])->fill([
                    'title' => $title, 'slug' => $slug, 'category' => 'Furniture', 'gallery' => $gallery ?: null, 'cover' => $gallery[0] ?? null,
                    'excerpt' => 'Browse our ' . strtolower($title) . ' - ask us for finishes, sizes and prices.', 'is_published' => (bool) $gallery, 'published_at' => $post->post_date,
                ])->save();
            }
            $this->count('furniture pages', 'ok');
        }
    }

    private function pm(int $postId, string $key): ?string
    {
        return DB::connection('wp')->table($this->p . 'postmeta')->where('post_id', $postId)->where('meta_key', $key)->value('meta_value');
    }

    private function opt(string $key): ?string
    {
        return DB::connection('wp')->table($this->p . 'options')->where('option_name', 'options_' . $key)->value('option_value');
    }

    /** Plain text from a WordPress field: no tags, no placeholder or spam text. */
    private function txt(?string $v): ?string
    {
        if ($v === null) return null;
        $t = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '\\n'], ' ', $v)), ENT_QUOTES)));
        $t = str_replace(["\u{FFFD}", '?s ', 'begins?from'], ["'", "'s ", 'begins - from'], $t);

        return ($t === '' || $this->isPlaceholder($t) || $this->isSpam($t)) ? null : trim($t, " \"\t");
    }

    private function link(?string $v): ?string
    {
        $a = $v ? @unserialize($v, ['allowed_classes' => false]) : null;
        $u = is_array($a) ? ($a['url'] ?? null) : null;
        if (! $u || $u === '#') return null;
        $path = trim((string) parse_url($u, PHP_URL_PATH), '/');
        $path = preg_replace('#^chiselwood/?#', '', $path);
        $map = ['about-us' => 'about', 'contact-us' => 'contact', 'perfect-partner' => 'partner-with-us', 'home-interior-price-calculator' => 'price-estimator/home',
            'kitchen-price-calculator' => 'price-estimator/kitchen', 'why-us' => 'why-us', 'interior-design-studio' => 'interior-design-studio'];

        return isset($map[$path]) ? $map[$path] : null;
    }

    /** Repeater rows "{$prefix}_{$i}_{$field}" from a page (or the options table when $postId is null). */
    private function rows(?int $postId, string $prefix, array $fields, int $max = 60): array
    {
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $row = [];
            foreach ($fields as $f) {
                $row[$f] = $postId ? $this->pm($postId, "{$prefix}_{$i}_{$f}") : $this->opt("{$prefix}_{$i}_{$f}");
            }
            if (count(array_filter($row, fn ($v) => $v !== null && $v !== '')) === 0) break;
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Everything else the old pages showed (home sections, about texts, partner types, galleries, partner logos ...)
     * is stored as one JSON document in settings ("web_blocks") that the new pages read.
     */
    private function importBlocks(): void
    {
        $page = fn (string $slug) => (int) DB::connection('wp')->table($this->p . 'posts')->where('post_type', 'page')->where('post_name', $slug)->value('ID');
        [$home, $about, $why, $partner, $career, $portfolio, $quote] = [$page('home'), $page('about-us'), $page('why-us'), $page('perfect-partner'), $page('career'), $page('portfolio'), $page('get-a-quote')];
        $img = fn ($id, $dir = 'website/blocks') => $id && ctype_digit((string) $id) ? $this->image((int) $id, $dir) : null;
        $imgs = fn ($v, $dir = 'website/blocks') => array_values(array_filter(array_map(fn ($id) => $this->image($id, $dir), $this->ids($v))));
        $clean = fn (array $rows) => array_values(array_filter($rows, fn ($r) => ! empty($r['title'])));

        $b = [];
        $b['contact'] = ['phone' => $this->txt($this->opt('contact_no')), 'phone2' => $this->txt($this->opt('second_contact_no')),
            'email' => $this->txt($this->opt('email_address')), 'address' => $this->txt($this->opt('office_address'))];
        $b['cities'] = array_values(array_filter(array_map(fn ($r) => $this->txt($r['location']), $this->rows(null, 'visit_location', ['location']))));
        $b['tagline'] = ['title' => $this->txt($this->pm($partner, 'banner_heading')), 'sub' => $this->txt($this->pm($partner, 'banner_sub_heading')), 'text' => $this->txt($this->pm($partner, 'banner_content'))];

        $b['slides'] = array_map(fn ($r) => ['eyebrow' => $this->txt($r['banner_subheading']), 'title' => $this->txt($r['banner_heading']), 'text' => $this->txt($r['banner_content']), 'image' => $img($r['banner_image'], 'website/hero')],
            $this->rows($home, 'home_content_0_banner_items', ['banner_subheading', 'banner_heading', 'banner_content', 'banner_image']));
        $b['why'] = $clean(array_map(fn ($r) => ['title' => $this->txt($r['title']), 'icon' => $img($r['icon'], 'website/icons')], $this->rows($home, 'home_content_1_choose_listing', ['title', 'icon'])));
        $b['about'] = ['text' => $this->txt($this->pm($home, 'home_content_2_content')),
            'usps' => array_values(array_filter(array_map(fn ($r) => $this->txt($r['text']), $this->rows($home, 'home_content_2_usp_listing', ['text']))))];
        $b['what_we_do'] = ['text' => $this->txt($this->pm($home, 'home_content_3_content')), 'gallery' => $imgs($this->pm($home, 'home_content_3_gallery')),
            'items' => $clean(array_map(fn ($r) => ['title' => $this->txt($r['heading']), 'icon' => $img($r['icon'], 'website/icons')], $this->rows($home, 'home_content_3_todo_list', ['heading', 'icon'])))];
        $b['offer'] = ['text' => $this->txt($this->pm($home, 'home_content_4_content')),
            'items' => $clean(array_map(fn ($r) => ['title' => $this->txt($r['heading']), 'icon' => $img($r['image'], 'website/icons'), 'image' => $img($r['back_image'])],
                $this->rows($home, 'home_content_4_offer_list', ['heading', 'image', 'back_image'])))];
        $b['services'] = $clean(array_map(fn ($r) => ['title' => $this->txt($r['item_heading']), 'text' => $this->txt($r['item_content']), 'image' => $img($r['item_image']), 'link' => $this->link($r['item_button_link'])],
            $this->rows($home, 'home_content_5_service_item', ['item_heading', 'item_content', 'item_image', 'item_button_link'])));
        $b['video_consult'] = ['eyebrow' => $this->txt($this->pm($home, 'home_content_6_subheading')), 'title' => $this->txt($this->pm($home, 'home_content_6_heading')),
            'text' => $this->txt($this->pm($home, 'home_content_6_content')), 'image' => $img($this->pm($home, 'home_content_6_image'))];
        $b['steps'] = $clean(array_map(function ($r) {
            $t = $this->txt($r['step_title']);
            preg_match('/\((\d+% payment)\)\s*(.*)/i', (string) $t, $m);

            return ['title' => $m ? trim($m[2]) : $t, 'note' => $m ? $m[1] : null, 'icon' => $this->image((int) $r['step_icon'], 'website/icons')];
        }, $this->rows(null, 'how_it_works_listing', ['step_title', 'step_icon'])));
        $b['stats'] = array_map(fn ($r) => ['value' => (int) $r['value'], 'plus' => str_contains((string) $r['if_plus'], 'plus'), 'label' => ucfirst(str_replace('chiselandwood', 'Chisel & Wood ', (string) $this->txt($r['title'])))],
            $this->rows($home, 'home_content_8_statistics_listing', ['value', 'title', 'if_plus']));
        $b['partners'] = $imgs($this->pm($home, 'home_content_9_partner_logo_gallery'), 'website/partners');
        $b['estimators'] = $clean(array_map(fn ($r) => ['title' => $this->txt($r['title']), 'text' => $this->txt($r['sub_heading']), 'icon' => $img($r['icon'], 'website/icons'), 'link' => $this->link($r['button'])],
            $this->rows($home, 'home_content_11_estimate_list', ['title', 'sub_heading', 'icon', 'button'])));
        $b['solutions'] = $clean(array_map(fn ($r) => ['title' => $this->txt($r['info']), 'image' => $img($r['image'], 'website/solutions')], $this->rows(null, 'solution_listing', ['info', 'image'])));
        $b['highlights'] = $clean(array_map(fn ($r) => ['title' => ucwords((string) $this->txt($r['title'])), 'images' => $imgs($r['image_gallery'], 'website/highlights')], $this->rows(null, 'hilight_listing', ['title', 'image_gallery'])));
        $b['safe'] = ['title' => $this->txt($this->opt('section_heading')),
            'items' => $clean(array_map(fn ($r) => ['title' => $this->txt($r['heading']), 'text' => $this->txt($r['short_content']), 'image' => $img($r['image'], 'website/icons')], $this->rows(null, 'safe_list', ['heading', 'short_content', 'image'])))];
        $b['about_page'] = array_values(array_filter(array_map(fn ($k) => ['title' => $this->txt($this->pm($about, "about_content_{$k}_heading")), 'text' => $this->txt($this->pm($about, "about_content_{$k}_content")),
            'image' => $img($this->pm($about, "about_content_{$k}_image"))], [0, 1, 2, 3]), fn ($r) => $r['title'] && $r['text']));
        $b['promises'] = $clean(array_map(fn ($r) => ['title' => trim($this->txt($r['heading']) . ' ' . $this->txt($r['info'])), 'icon' => $img($r['icon'], 'website/icons')],
            $this->rows($about, 'about_content_7_content', ['heading', 'info', 'icon'])));
        $b['offer_steps'] = $clean(array_map(fn ($r) => ['title' => $this->txt($r['heading']), 'image' => $img($r['image']), 'icon' => $img($r['icon'], 'website/icons')],
            $this->rows($why, 'why_us_content_3_what_we_offer_content', ['heading', 'image', 'icon'])));
        $b['partner_types'] = $clean(array_map(fn ($r) => ['title' => $this->txt($r['heading']), 'sub' => $this->txt($r['sub_heading']),
            'text' => WebHtml::clean($this->isPlaceholder($r['content']) ? null : $r['content']), 'image' => $img($r['image'])],
            $this->rows($partner, 'perfect_partner', ['heading', 'sub_heading', 'content', 'image'])));
        $b['career'] = ['text' => $this->txt($this->pm($career, 'career_info'))];
        $b['portfolio'] = ['title' => $this->txt($this->pm($portfolio, 'portfolio_content_0_heading')), 'text' => $this->txt($this->pm($portfolio, 'portfolio_content_0_content')),
            'gallery' => $imgs($this->pm($portfolio, 'portfolio_content_1_project_gallery'), 'website/portfolio')];

        Setting::set('web_blocks', json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'website');
        // the old site's real contact details become the website's, unless someone already set them in the portal
        foreach (['web_phone' => $b['contact']['phone'], 'web_email' => $b['contact']['email'], 'web_address' => $b['contact']['address'],
                     'web_whatsapp' => $b['contact']['phone'] ? '91' . substr(preg_replace('/\D/', '', $b['contact']['phone']), -10) : null] as $k => $v) {
            if ($v && ! setting($k)) {
                Setting::set($k, $v, 'website');
            }
        }
        $this->stats['page sections'] = ['ok' => count(array_filter($b)), 'skip' => 0];
    }

    private function ids($v): array
    {
        if (! $v) return [];
        $a = @unserialize($v, ['allowed_classes' => false]);

        return is_array($a) ? array_values(array_filter(array_map('intval', $a))) : (ctype_digit((string) $v) ? [(int) $v] : []);
    }

    private function sourceFile(int $attachmentId): ?string
    {
        $rel = DB::connection('wp')->table($this->p . 'postmeta')->where('post_id', $attachmentId)->where('meta_key', '_wp_attached_file')->value('meta_value');
        if (! $rel || str_contains($rel, '..')) return null;
        $path = $this->uploads . '/' . ltrim($rel, '/');

        return is_file($path) ? $path : null;
    }

    /** Re-encode an image (max 1600 px wide) onto the public disk; returns its path or null. */
    private function image(int $attachmentId, string $dir): ?string
    {
        $src = $this->sourceFile($attachmentId);
        if (! $src) return null;
        $info = @getimagesize($src);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) return null;

        $name = $dir . '/' . Str::slug(pathinfo($src, PATHINFO_FILENAME)) . '-' . $attachmentId . ($info[2] === IMAGETYPE_PNG ? '.png' : '.jpg');
        if (Storage::disk('public')->exists($name) || $this->option('dry')) return $name;

        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($src), IMAGETYPE_PNG => @imagecreatefrompng($src),
            IMAGETYPE_WEBP => @imagecreatefromwebp($src), IMAGETYPE_GIF => @imagecreatefromgif($src),
        };
        if (! $img) return null;
        if ($info[2] === IMAGETYPE_PNG) {
            imagealphablending($img, false);
            imagesavealpha($img, true);       // keep transparent backgrounds transparent
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        if ($w > 1600) {
            $nh = (int) round($h * 1600 / $w);
            $n = imagecreatetruecolor(1600, $nh);
            imagealphablending($n, false); imagesavealpha($n, true);
            imagecopyresampled($n, $img, 0, 0, 0, 0, 1600, $nh, $w, $h);
            $img = $n;
        }
        ob_start();
        $info[2] === IMAGETYPE_PNG ? imagepng($img, null, 8) : imagejpeg($img, null, 82);
        Storage::disk('public')->put($name, ob_get_clean());

        return $name;
    }

    private function pdf(int $attachmentId, string $dir): ?string
    {
        $src = $this->sourceFile($attachmentId);
        if (! $src || strtolower(pathinfo($src, PATHINFO_EXTENSION)) !== 'pdf' || file_get_contents($src, false, null, 0, 5) !== '%PDF-') return null;
        $name = $dir . '/' . Str::slug(pathinfo($src, PATHINFO_FILENAME)) . '-' . $attachmentId . '.pdf';
        if (! Storage::disk('public')->exists($name) && ! $this->option('dry')) {
            Storage::disk('public')->put($name, fopen($src, 'r'));
        }

        return $name;
    }
}
