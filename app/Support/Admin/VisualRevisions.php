<?php

namespace App\Support\Admin;

use App\Models\VisualCatalogueEntry;
use App\Models\VisualCatalogueRevision;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Visual Catalogue & Mini Wiki revisions (VC-04 / VC-05). Drafts never touch the Studio; "approve & publish"
 * replaces the entry's artwork and learning text in one transaction, keeping its id, key, name, category and
 * aliases (the creative configuration) unchanged. Rollback publishes a NEW revision that restores an earlier one.
 * The imported catalogue content is kept as revision 1 the first time an entry is revised.
 */
class VisualRevisions
{
    public const MAX_SVG = 400000;

    /** Rejects anything but a self-contained static SVG (no script, handlers, external or javascript: links). */
    public static function validateSvg(string $svg): ?string
    {
        $s = trim($svg);
        if ($s === '') {
            return 'Add the SVG artwork.';
        }
        if (strlen($s) > self::MAX_SVG) {
            return 'The SVG is larger than 400 KB.';
        }
        if (! preg_match('#^(<\?xml[^>]*>\s*)?<svg[\s>]#i', $s) || ! preg_match('#</svg>\s*$#i', $s)) {
            return 'The artwork must be a single <svg> element.';
        }
        if (preg_match('#<\s*(script|foreignObject|iframe|object|embed)\b|\son\w+\s*=|javascript:|<!ENTITY|<!DOCTYPE#i', $s)) {
            return 'The SVG contains scripts, event handlers or embedded documents, which are not allowed.';
        }
        if (preg_match('#(href|src)\s*=\s*["\']\s*(https?:)?//#i', $s)) {
            return 'The SVG must not load external files.';
        }
        libxml_use_internal_errors(true);
        $ok = simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET) !== false;
        libxml_clear_errors();

        return $ok ? null : 'The SVG is not well-formed XML.';
    }

    private static function baseline(VisualCatalogueEntry $e): void
    {
        if (VisualCatalogueRevision::where('vc_id', $e->vc_id)->exists()) {
            return;
        }
        VisualCatalogueRevision::create([
            'vc_id' => $e->vc_id, 'revision' => 1, 'state' => 'published', 'svg' => $e->svg, 'visual_status' => $e->status,
            'definition' => $e->definition, 'instructions' => $e->instructions, 'reason' => 'Imported catalogue content (V1.37 snapshot)',
            'published_at' => $e->updated_at ?? now(),
        ]);
    }

    private static function next(string $vc): int
    {
        return (int) VisualCatalogueRevision::where('vc_id', $vc)->lockForUpdate()->max('revision') + 1;
    }

    public static function draft(VisualCatalogueEntry $e, array $data, string $reason): VisualCatalogueRevision
    {
        if ($err = self::validateSvg((string) $data['svg'])) {
            throw new RuntimeException($err);
        }

        return DB::transaction(function () use ($e, $data, $reason) {
            self::baseline($e);
            $r = VisualCatalogueRevision::create([
                'vc_id' => $e->vc_id, 'revision' => self::next($e->vc_id), 'state' => 'draft', 'svg' => trim($data['svg']),
                'visual_status' => $data['visual_status'] ?? $e->status, 'definition' => $data['definition'] ?? null,
                'instructions' => $data['instructions'] ?? null, 'reason' => $reason, 'created_by' => auth()->id(),
            ]);
            Audit::log('Visual revision drafted', $e->vc_id.' r'.$r->revision, $reason);

            return $r;
        });
    }

    /** Approve & publish a draft atomically (VC-04). */
    public static function publish(VisualCatalogueRevision $r, string $reason): void
    {
        if ($r->state !== 'draft') {
            throw new RuntimeException('Only a draft revision can be published.');
        }
        if ($err = self::validateSvg((string) $r->svg)) {
            throw new RuntimeException($err);
        }
        DB::transaction(function () use ($r, $reason) {
            $e = VisualCatalogueEntry::where('vc_id', $r->vc_id)->lockForUpdate()->firstOrFail();
            self::apply($e, $r);
            Audit::log('Visual revision published', $r->vc_id.' r'.$r->revision, $reason);
        });
    }

    public static function reject(VisualCatalogueRevision $r, string $reason): void
    {
        if ($r->state !== 'draft') {
            throw new RuntimeException('Only a draft revision can be rejected.');
        }
        $r->update(['state' => 'rejected']);
        Audit::log('Visual revision rejected', $r->vc_id.' r'.$r->revision, $reason);
    }

    /** Restore an earlier published revision as a NEW published revision (VC-05). */
    public static function rollback(VisualCatalogueRevision $target, string $reason): VisualCatalogueRevision
    {
        if (! in_array($target->state, ['published', 'superseded'], true)) {
            throw new RuntimeException('Only a previously approved revision can be restored.');
        }

        return DB::transaction(function () use ($target, $reason) {
            $e = VisualCatalogueEntry::where('vc_id', $target->vc_id)->lockForUpdate()->firstOrFail();
            $current = VisualCatalogueRevision::where('vc_id', $e->vc_id)->where('state', 'published')->first();
            if ($current && $current->id === $target->id) {
                throw new RuntimeException('This revision is already the published one.');
            }
            $r = VisualCatalogueRevision::create([
                'vc_id' => $e->vc_id, 'revision' => self::next($e->vc_id), 'state' => 'draft', 'svg' => $target->svg,
                'visual_status' => $target->visual_status, 'definition' => $target->definition, 'instructions' => $target->instructions,
                'reason' => $reason, 'restores_revision' => $target->revision, 'created_by' => auth()->id(),
            ]);
            self::apply($e, $r);
            Audit::log('Visual revision rolled back', $e->vc_id.' r'.$r->revision.' restores r'.$target->revision, $reason);

            return $r;
        });
    }

    private static function apply(VisualCatalogueEntry $e, VisualCatalogueRevision $r): void
    {
        VisualCatalogueRevision::where('vc_id', $e->vc_id)->where('state', 'published')->update(['state' => 'superseded']);
        $r->forceFill(['state' => 'published', 'published_by' => auth()->id(), 'published_at' => now()])->save();
        // Artwork and learning text only: vc_id, key, name, category and aliases (creative configuration) are untouched.
        $e->forceFill([
            'svg' => $r->svg, 'status' => $r->visual_status, 'definition' => $r->definition, 'instructions' => $r->instructions,
            'revision' => (string) $r->revision, 'definition_source' => 'admin', 'hash' => hash('sha256', $r->svg.'|'.$r->definition.'|'.$r->instructions),
        ])->save();
    }
}
