<?php

namespace App\Console\Commands;

use App\Models\JobOpening;
use App\Models\WebEntry;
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
