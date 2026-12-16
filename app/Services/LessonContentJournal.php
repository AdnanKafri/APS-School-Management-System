<?php

namespace App\Services;

use RuntimeException;

final class LessonContentJournal
{
    public const MAX_PATHS = 400;
    public const MAX_BYTES = 65536;
    public const LEGACY_MAX_PATHS = 30; // Preserve v1 manifests from the former 30-file profile.
    public const ID_PATTERN = '[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}';

    public static function path(string $id, int $position, string $extension): string
    {
        // Reserve the last four UUID digits for this journal's paths, without changing the existing filename shape.
        return sprintf('files/%s%04d.%s', substr($id, 0, -4), $position, $extension);
    }

    public static function append($handle, array $line): void
    {
        $bytes = json_encode($line, JSON_THROW_ON_ERROR)."\n";
        $position = ftell($handle);
        if ($position === false || $position + strlen($bytes) > self::MAX_BYTES
            || fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle)
            || (function_exists('fsync') && !fsync($handle))) {
            throw new RuntimeException('Unable to persist private upload journal.');
        }
    }

    public static function read($handle, string $id): ?array
    {
        $bytes = stream_get_contents($handle, self::MAX_BYTES + 1);
        if (!is_string($bytes) || strlen($bytes) > self::MAX_BYTES || $bytes === '') return null;
        $legacy = json_decode($bytes, false, 8);
        if ($legacy instanceof \stdClass && array_keys(get_object_vars($legacy)) === ['paths']) {
            if (!preg_match('/\A\s*\{\s*"paths"\s*:\s*\[[^\[\]{}]*\]\s*\}\s*\z/', $bytes)) return null;
            $paths = $legacy->paths;
            if (!is_array($paths) || count($paths) > self::LEGACY_MAX_PATHS) return null;
            foreach ($paths as $path) if (!self::legacyPath($path)) return null;
            if (count(array_unique($paths)) !== count($paths)) return null;
            return ['state'=>'legacy', 'parent'=>null, 'paths'=>$paths];
        }

        // A torn final record cannot authorize a deletion. Leave the entire manifest for review.
        if (substr($bytes, -1) !== "\n") return null;
        $lines = explode("\n", substr($bytes, 0, -1));
        if (count($lines) > self::MAX_PATHS + 2) return null;
        $first = array_shift($lines);
        $header = self::decodeLine($first);
        if (!is_array($header) || ($header['operation'] ?? null) !== $id || substr($id, -4) !== '0000') return null;
        $bulk = ($header['version'] ?? null) === 3;
        if ($bulk) {
            if (array_keys($header) !== ['version','operation','receipt','scope'] || !is_int($header['receipt'])
                || $header['receipt'] < 1 || !in_array($header['scope'], ['stage','publish'], true)) return null;
        } elseif (array_keys($header) !== ['version','operation','parent'] || $header['version'] !== 2
            || ($header['parent'] !== null && (!is_int($header['parent']) || $header['parent'] < 1))) return null;

        $state = 'staged';
        $paths = [];
        foreach ($lines as $line) {
            $record = self::decodeLine($line);
            if (!is_array($record) || $state !== 'staged') return null;
            $states = $bulk && $header['scope'] === 'stage' ? ['sealed','uncertain','blocked'] : ['abandoned','committed','uncertain','blocked'];
            if (array_keys($record) === ['state'] && in_array($record['state'], $states, true)) {
                $state = $record['state'];
                continue;
            }
            if (array_keys($record) !== ['path'] || !is_string($record['path'])
                || !preg_match('~\\.([a-z0-9]{1,10})$~D', $record['path'], $match)
                || count($paths) >= self::MAX_PATHS
                || $record['path'] !== self::path($id, count($paths) + 1, $match[1])) return null;
            $paths[] = $record['path'];
        }
        $record = ['state'=>$state, 'parent'=>$header['parent'] ?? null, 'paths'=>$paths];
        if ($bulk) $record += ['receipt'=>$header['receipt'],'scope'=>$header['scope']];
        return $record;
    }

    private static function decodeLine(string $line): ?array
    {
        $decoded = json_decode($line, true, 8);
        return is_array($decoded) && json_encode($decoded) === $line ? $decoded : null;
    }

    public static function legacyPath($path): bool
    {
        return is_string($path) && (bool) preg_match('~^files/'.self::ID_PATTERN.'\\.[a-z0-9]{1,10}$~D', $path);
    }
}
