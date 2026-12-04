<?php

namespace App\Http\Controllers\WebAdmin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\WebHtml;
use App\Support\Website;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Page sections (config/website_sections.php): banner slides, headings, FAQs, counters, logos, about blocks ...
 * Values are stored in the "web_blocks" setting under each field's dot path.
 */
class SectionController extends Controller
{
    public function index()
    {
        $sections = collect(config('website_sections'))->map(fn ($s, $key) => $s + ['key' => $key])->groupBy('page');

        return view('webadmin.sections.index', ['groups' => $sections]);
    }

    public function edit(string $section)
    {
        $s = $this->section($section);
        $values = [];
        foreach ($s['fields'] as $path => $f) {
            $values[$path] = $this->current($path, $f);
        }

        return view('webadmin.sections.edit', ['key' => $section, 'section' => $s, 'values' => $values]);
    }

    public function update(Request $r, string $section)
    {
        $s = $this->section($section);
        $in = (array) $r->input('f', []);
        $files = (array) ($r->allFiles()['files'] ?? []);
        $remove = (array) $r->input('remove', []);

        $blocks = json_decode((string) setting('web_blocks'), true) ?: [];
        foreach ($s['fields'] as $path => $f) {
            $value = $this->value($f, $in[$path] ?? null, $files[$path] ?? null, ! empty($remove[$path]), $path);
            data_set($blocks, $path, $value);
        }
        Setting::set('web_blocks', json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'website');

        return redirect()->route('webadmin.sections.edit', $section)->with('success', '"' . $s['label'] . '" saved - the website shows it now.');
    }

    private function section(string $key): array
    {
        $s = config("website_sections.$key");
        abort_unless(is_array($s), 404);

        return $s;
    }

    /** What the editor shows: the saved value, else the default (lists get their per-row fills). */
    private function current(string $path, array $f)
    {
        return match ($f[0]) {
            'list' => Website::rows($path),
            'images', 'lines' => array_values((array) (Website::blocks($path) ?: ($f['default'] ?? []))),
            'text', 'textarea', 'html' => Website::text($path),
            default => Website::blocks($path) ?? ($f['default'] ?? null),
        };
    }

    /** Turns one submitted field into the value to store. */
    private function value(array $f, $in, $file, bool $remove, string $label)
    {
        switch ($f[0]) {
            case 'text':
                return $this->str($in, 300, $label);
            case 'textarea':
                return $this->str($in, 4000, $label);
            case 'html':
                return WebHtml::clean($this->str($in, 20000, $label));
            case 'number':
                return is_numeric($in) ? (int) $in : 0;
            case 'bool':
                return (bool) $in;
            case 'lines':
                return array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 200), preg_split('/\r?\n/', (string) $in))));
            case 'image':
                if ($file instanceof UploadedFile) {
                    return $this->store($file, $label);
                }

                return $remove ? null : $this->path($in);
            case 'images':
                $keep = array_values(array_filter(array_map([$this, 'path'], (array) $in)));
                foreach ((array) $file as $up) {
                    if ($up instanceof UploadedFile) {
                        $keep[] = $this->store($up, $label);
                    }
                }

                return $keep;
            case 'list':
                $rows = [];
                foreach ((array) $in as $i => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $out = [];
                    foreach ($f['item'] as $k => $sub) {
                        $out[$k] = $this->value($sub, $row[$k] ?? null, $file[$i][$k] ?? null, ! empty($row['_remove_' . $k]), $label);
                    }
                    if (count(array_filter($out, fn ($v) => $v !== null && $v !== '' && $v !== [] && $v !== false && $v !== 0))) {
                        $rows[] = $out;
                    }
                }

                return $rows;
        }

        return null;
    }

    private function str($v, int $max, string $label): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = trim((string) $v);
        if (mb_strlen($v) > $max) {
            throw ValidationException::withMessages(['f' => "One of the texts in “{$label}” is longer than {$max} characters."]);
        }

        return $v === '' ? null : $v;
    }

    /** An existing image path sent back by the form - only paths inside the public disk's website folder are accepted. */
    private function path($v): ?string
    {
        $v = is_string($v) ? trim($v) : '';

        return ($v !== '' && str_starts_with($v, 'website/') && ! str_contains($v, '..')) ? $v : null;
    }

    private function store(UploadedFile $file, string $label): string
    {
        $ok = in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)
            && str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() <= 6 * 1024 * 1024;
        if (! $ok) {
            throw ValidationException::withMessages(['files' => "An upload in “{$label}” is not an image under 6 MB (JPG, PNG, WebP or GIF)."]);
        }

        return $file->store('website/sections', 'public');
    }
}
