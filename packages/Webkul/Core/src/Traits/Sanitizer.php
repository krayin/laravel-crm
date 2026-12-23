<?php

namespace Webkul\Core\Traits;

use enshrined\svgSanitize\data\AllowedAttributes;
use enshrined\svgSanitize\data\AllowedTags;
use enshrined\svgSanitize\Sanitizer as MainSanitizer;
use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Trait for sanitizing SVG uploads to prevent security vulnerabilities.
 */
trait Sanitizer
{
    /**
     * Sanitize rich-text (TinyMCE/editor) HTML with an allowlist, removing scripts, event handlers,
     * `javascript:` URIs and other active content while keeping safe formatting and links.
     *
     * This provides the server-side boundary that client-side TinyMCE filtering cannot, so a crafted
     * request submitted directly to an endpoint can never store an executable payload.
     */
    public function sanitizeHtml(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $config = HTMLPurifier_Config::createDefault();

        /**
         * Disable the on-disk definition cache so the vendor directory is never written to; config
         * and rich-text saves are infrequent, so the small extra cost is irrelevant.
         */
        $config->set('Cache.DefinitionImpl', null);

        /**
         * Preserve `target="_blank"` links (used by the default footer) while neutralising tab-nabbing.
         */
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.TargetBlank', true);

        return (new HTMLPurifier($config))->purify($html);
    }

    /**
     * Sanitize an SVG file to remove potentially malicious content.
     */
    public function sanitizeSvg(string $path, UploadedFile $file): void
    {
        try {
            $contents = Storage::get($path);
            
            if (! is_string($contents)) {
                throw new RuntimeException('Unable to read the uploaded file.');
            }

            $clean = $this->cleanUpload($contents, $file, $path);
            
            if ($clean !== $contents && ! Storage::put($path, $clean)) {
                throw new RuntimeException('Unable to save the sanitized file.');
            }
        } catch (\Throwable $e) {
            Storage::delete($path);
            throw $e;
        }
    }

    public function storeSanitizedUpload(UploadedFile $file, string $directory, ?string $disk = null): string
    {
        $path = $file->hashName($directory);
        $contents = $file->get();
        $clean = $this->cleanUpload($contents, $file, $path);
        
        if (! Storage::disk($disk)->put($path, $clean)) {
            throw new RuntimeException('Unable to store the uploaded file.');
        }

        return $path;
    }

    private function cleanUpload(string $contents, UploadedFile $file, string $path): string
    {
        if (! $this->isSvgFile($file) && ! $this->isSvgPath($path) && ! $this->hasSvgMarkup($contents)) {
            return $contents;
        }

        $sanitizer = new MainSanitizer;
        $sanitizer->setAllowedAttrs(new AllowedAttributes);
        $sanitizer->setAllowedTags(new AllowedTags);
        $sanitizer->minify(true);
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->removeXMLTag(true);
        $sanitizer->setXMLOptions(LIBXML_NONET | LIBXML_NOBLANKS);

        $clean = $sanitizer->sanitize($contents);
        
        if (! is_string($clean) || trim($clean) === '') {
            throw ValidationException::withMessages(['file' => trans('validation.image', ['attribute' => 'SVG'])]);
        }

        return $clean;
    }

    /**
     * Whether the client named the upload as an SVG. This is only one of the signals used, because
     * the name is attacker-controlled; see isSvgPath() and hasSvgMarkup().
     */
    public function isSvgFile(UploadedFile $file): bool
    {
        return str_contains(strtolower((string) $file->getClientOriginalExtension()), 'svg');
    }

    /**
     * Whether the path the file was actually stored under is an SVG. Upload handlers that derive the
     * stored extension from the file's own content land here even when the client named it otherwise.
     */
    public function isSvgPath(string $path): bool
    {
        return str_contains(strtolower((string) pathinfo($path, PATHINFO_EXTENSION)), 'svg');
    }

    /**
     * Whether the stored bytes actually contain SVG markup, whatever the file is called.
     */
    public function hasSvgMarkup(string $contents): bool
    {
        return (bool) preg_match('/<\s*svg\b/i', $contents);
    }
}
