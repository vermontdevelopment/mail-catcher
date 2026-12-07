<?php

namespace VermontDevelopment\MailCatcher\Models;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * @property int $id
 * @property string $uuid
 * @property string|null $message_id
 * @property string|null $subject
 * @property array $from_addresses
 * @property array $to_addresses
 * @property array|null $cc_addresses
 * @property array|null $bcc_addresses
 * @property array|null $reply_to_addresses
 * @property string|null $html_body
 * @property string|null $text_body
 * @property array|null $attachments
 * @property int $size
 * @property \Illuminate\Support\Carbon|null $read_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class CaughtMail extends Model
{
    use Prunable;

    protected $table = 'caught_mails';

    protected $guarded = [];

    protected $casts = [
        'from_addresses' => 'array',
        'to_addresses' => 'array',
        'cc_addresses' => 'array',
        'bcc_addresses' => 'array',
        'reply_to_addresses' => 'array',
        'attachments' => 'array',
        'size' => 'integer',
        'read_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Files go away with the row: manual delete and prune share this
        // Throws on bad config/uuid before the row is removed
        static::deleting(fn (CaughtMail $caughtMail) => $caughtMail->directoryPath());

        static::deleted(function (CaughtMail $caughtMail) {
            static::disk()->deleteDirectory($caughtMail->directoryPath());
        });
    }

    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(config('mail-catcher.disk'));
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(static::retentionDays()));
    }

    public static function retentionDays(): int
    {
        // 0 would prune everything daily
        return max(1, (int) config('mail-catcher.retentionDays'));
    }

    public function scopeSearch(Builder $query, string $search, bool $includeBody = false): void
    {
        if ($search === '') {
            return;
        }

        // "!" is the escape char: works on MySQL/MariaDB and SQLite alike
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
        $grammar = $query->getQuery()->getGrammar();
        $columns = ['subject', 'from_addresses', 'to_addresses', 'cc_addresses', 'bcc_addresses'];

        if ($includeBody) {
            array_push($columns, 'html_body', 'text_body');
        }

        $query->where(function (Builder $query) use ($pattern, $grammar, $columns) {
            foreach ($columns as $column) {
                // LOWER() because JSON columns use a case-sensitive collation on MySQL
                $query->orWhereRaw('LOWER('.$grammar->wrap($column).") LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    /**
     * Applies list filters: search (optionally also in bodies) and unread only.
     *
     * @param  array{search?: string, unread?: bool, body?: bool}  $filters
     */
    public function scopeFilter(Builder $query, array $filters): void
    {
        $query->search((string) ($filters['search'] ?? ''), (bool) ($filters['body'] ?? false));

        if (! empty($filters['unread'])) {
            $query->whereNull('read_at');
        }
    }

    /**
     * Normalized list filters from the query string or form input.
     *
     * @return array{search: string, unread: bool, body: bool}
     */
    public static function listFilters(Request $request): array
    {
        $search = $request->input('search');

        return [
            'search' => is_string($search) ? trim($search) : '',
            'unread' => $request->boolean('unread'),
            'body' => $request->boolean('body'),
        ];
    }

    /**
     * True when the filters narrow the list (body alone does nothing).
     */
    public static function hasActiveFilters(array $filters): bool
    {
        return $filters['search'] !== '' || $filters['unread'];
    }

    /**
     * Query string array for list links: only non-empty values.
     */
    public static function listQuery(array $filters, ?int $page = null): array
    {
        $query = [];

        if ($filters['search'] !== '') {
            $query['search'] = $filters['search'];
        }

        if ($filters['unread']) {
            $query['unread'] = 1;
        }

        if ($filters['body']) {
            $query['body'] = 1;
        }

        if ($page !== null && $page > 1) {
            $query['page'] = $page;
        }

        return $query;
    }

    /**
     * Content types the browser may show inline (no SVG/HTML, those can run scripts).
     */
    private const previewableTypes = ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /**
     * Allowlisted content type of an attachment, or null when it must be downloaded only.
     */
    public static function previewContentType(array $attachment): ?string
    {
        $type = strtolower(trim(explode(';', (string) ($attachment['contentType'] ?? ''))[0]));

        return in_array($type, self::previewableTypes, true) ? $type : null;
    }

    public static function isPreviewable(array $attachment): bool
    {
        return static::previewContentType($attachment) !== null;
    }

    public static function baseDirectory(): string
    {
        $directory = trim((string) config('mail-catcher.directory'), '/');

        // Empty directory would make "delete all" wipe the whole disk root
        if ($directory === '') {
            throw new RuntimeException('Config mail-catcher.directory must not be empty.');
        }

        if (in_array('..', explode('/', $directory), true)) {
            throw new RuntimeException('Config mail-catcher.directory must not contain "..".');
        }

        return $directory;
    }

    public function directoryPath(): string
    {
        // Empty uuid would point to the base directory with all mails
        if ((string) $this->uuid === '') {
            throw new RuntimeException('Caught mail has no uuid.');
        }

        return static::baseDirectory().'/'.$this->uuid;
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function senderName(): string
    {
        $sender = $this->from_addresses[0] ?? null;

        if ($sender === null) {
            return '';
        }

        return ($sender['name'] ?? '') !== '' ? $sender['name'] : $sender['address'];
    }

    public function rawPath(): string
    {
        return $this->directoryPath().'/message.eml';
    }

    public function attachmentPath(int $index): string
    {
        return $this->directoryPath().'/attachments/'.$index;
    }

    public function attachment(int $index): ?array
    {
        foreach ($this->attachments ?? [] as $attachment) {
            if ($attachment['index'] === $index) {
                return $attachment;
            }
        }

        return null;
    }

    public function attachmentCount(): int
    {
        return count($this->attachments ?? []);
    }

    public function formattedFrom(): string
    {
        return static::formatAddresses($this->from_addresses);
    }

    public function formattedTo(): string
    {
        return static::formatAddresses($this->to_addresses);
    }

    public function formattedCc(): string
    {
        return static::formatAddresses($this->cc_addresses);
    }

    public function formattedBcc(): string
    {
        return static::formatAddresses($this->bcc_addresses);
    }

    public function formattedReplyTo(): string
    {
        return static::formatAddresses($this->reply_to_addresses);
    }

    public function formattedSize(): string
    {
        return static::formatBytes($this->size);
    }

    /**
     * First part of the raw .eml, safe to print as text.
     */
    public function rawPreview(int $maxBytes = 200000): string
    {
        $stream = static::disk()->readStream($this->rawPath());

        if (! is_resource($stream)) {
            return '';
        }

        $content = stream_get_contents($stream, $maxBytes);
        fclose($stream);

        // Cut may split a multibyte character
        return mb_scrub((string) $content, 'UTF-8');
    }

    public function isRawTruncated(int $maxBytes = 200000): bool
    {
        return $this->size > $maxBytes;
    }

    /**
     * HTML body prepared for the sandboxed preview iframe.
     */
    public function previewHtml(): string
    {
        $html = $this->html_body ?? '';

        // Inline images become data: URIs; the sandboxed iframe has an opaque origin,
        // so requests to authenticated routes would not carry the session cookie
        $dataUris = [];
        $html = preg_replace_callback('/cid:([^\s"\'<>)]+)/i', function (array $match) use (&$dataUris) {
            $contentId = rawurldecode($match[1]);

            if (! array_key_exists($contentId, $dataUris)) {
                $dataUris[$contentId] = $this->inlineDataUri($contentId);
            }

            return $dataUris[$contentId] ?? $match[0];
        }, $html);

        // Open links in a new window (iframe sandbox allows popups only)
        $html = preg_replace('/<head(\s[^>]*)?>/i', '$0<base target="_blank">', $html, 1, $count);

        return $count > 0 ? $html : '<base target="_blank">'.$html;
    }

    public function downloadFileName(): string
    {
        $name = static::sanitizeFileName(Str::limit($this->subject ?? '', 100, ''));

        return ($name !== '' ? $name : 'mail-'.$this->id).'.eml';
    }

    public static function sanitizeFileName(string $fileName): string
    {
        // Strip path separators, quotes and control characters
        return trim(preg_replace('/[\x00-\x1F\x7F\/\\\\"%]+/u', '_', $fileName) ?? '', " ._");
    }

    public static function formatAddresses(?array $addresses): string
    {
        return collect($addresses ?? [])
            ->map(fn (array $address) => $address['name'] !== '' && $address['name'] !== null
                ? $address['name'].' <'.$address['address'].'>'
                : $address['address'])
            ->implode(', ');
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' kB';
        }

        return round($bytes / 1024 / 1024, 1).' MB';
    }

    private function inlineDataUri(string $contentId): ?string
    {
        // Original HTML references inline parts by name, the raw message by Content-ID
        $attachment = collect($this->attachments ?? [])->first(
            fn (array $attachment) => $attachment['contentId'] === $contentId || $attachment['fileName'] === $contentId
        );

        if ($attachment === null) {
            return null;
        }

        $content = static::disk()->get($this->attachmentPath($attachment['index']));

        return $content === null ? null : 'data:'.$attachment['contentType'].';base64,'.base64_encode($content);
    }
}
