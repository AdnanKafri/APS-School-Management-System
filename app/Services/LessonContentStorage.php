<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class LessonContentStorage
{
    public const DISK = 'lesson_content_private';
    private $handle;
    private $journal;
    private $operation;
    private $parentId;
    private $bulkScope;
    private $capacityLock;
    private $copyDeadline;
    private $journalWritable = false;
    private $blocked = false;
    private $paths = [];

    public function disk()
    {
        return Storage::disk(self::DISK);
    }

    // A null parent is only for staging which will never become a database attachment.
    public function begin(?int $parentId = null)
    {
        $this->openJournal($parentId);
    }

    public function beginBulk(int $receipt, string $scope): void
    {
        if ($receipt < 1 || !in_array($scope, ['stage','publish'], true)) throw new RuntimeException('Invalid bulk journal identity.');
        $this->openJournal(null, $receipt, $scope);
    }

    private function openJournal(?int $parentId, ?int $receipt = null, ?string $scope = null): void
    {
        if ($this->operation || ($parentId !== null && $parentId < 1)) throw new RuntimeException('Invalid upload operation.');
        $directory = $this->directory('journals', true);
        $operation = substr((string) Str::uuid(), 0, -4).'0000';
        $journal = $directory.DIRECTORY_SEPARATOR.$operation.'.json';
        $handle = @fopen($journal, 'x+b');
        if (!$handle) throw new RuntimeException('Unable to establish private upload journal.');
        $this->handle = $handle;
        $this->journal = $journal;
        $this->operation = $operation;
        $this->parentId = $parentId;
        $this->bulkScope = $scope;
        if (!flock($handle, LOCK_EX)) throw new RuntimeException('Unable to lock private upload journal.');
        $this->makePrivate($journal);
        $this->record($scope === null ? ['version'=>2, 'operation'=>$operation, 'parent'=>$parentId]
            : ['version'=>3, 'operation'=>$operation, 'receipt'=>$receipt, 'scope'=>$scope]);
    }

    private function record(array $line)
    {
        $this->journalWritable = false;
        LessonContentJournal::append($this->handle, $line);
        $this->journalWritable = true;
    }

    public function store($file, $extension)
    {
        if (!$this->journalWritable || count($this->paths) >= LessonContentJournal::MAX_PATHS
            || !is_string($extension) || !preg_match('/^[a-z0-9]{1,10}$/D', $extension)) {
            throw new RuntimeException('Invalid private attachment write.');
        }
        $path = LessonContentJournal::path($this->operation, count($this->paths) + 1, $extension);
        $target = $this->directory('files', true).DIRECTORY_SEPARATOR.basename($path);
        if (file_exists($target) || is_link($target)) throw new RuntimeException('Private attachment path collision.');
        $size = $file->getSize();
        $input = @fopen($file->getPathname(), 'rb');
        if (!$input || !is_int($size) || $size < 0 || $size === PHP_INT_MAX) {
            if ($input) fclose($input);
            throw new RuntimeException('Unable to read attachment source.');
        }
        try {
            // A complete intent is on disk before opening the exclusive output.
            $this->record(['path'=>$path]);
            $this->paths[] = $path;
            $output = @fopen($target, 'x+b');
            if (!$output) {
                clearstatcache(true, $target);
                $this->blocked = file_exists($target) || is_link($target);
                throw new RuntimeException('Unable to create private attachment.');
            }
            try {
                $this->makePrivate($target);
                if ($this->copyBytes($input, $output, $size + 1) !== $size || !fflush($output)
                    || (function_exists('fsync') && !fsync($output))) {
                    throw new RuntimeException('Unable to store complete attachment.');
                }
            } finally { fclose($output); }
            return $path;
        } finally { fclose($input); }
    }

    protected function copyBytes($input, $output, int $maximum)
    {
        if ($this->copyDeadline === null) return @stream_copy_to_stream($input, $output, $maximum);
        $total = 0;
        while ($total < $maximum && !feof($input)) {
            $this->checkDeadline();
            $chunk = @fread($input, min(1048576, $maximum - $total));
            if ($chunk === false) return false;
            if ($chunk === '') break;
            $size = strlen($chunk);
            if (@fwrite($output, $chunk) !== $size) return false;
            $total += $size;
        }
        return $total;
    }

    private function checkDeadline(): void
    {
        if ($this->copyDeadline !== null && hrtime(true) / 1000000000 > $this->copyDeadline) {
            throw new RuntimeException('Private copy exceeded its runtime budget.');
        }
    }

    private function makePrivate(string $path): void
    {
        if (PHP_OS_FAMILY !== 'Windows' && !@chmod($path, 0600)) throw new RuntimeException('Unable to protect private attachment storage.');
    }

    // Internal only: use one validated upload and an approved disk budget, never browser-supplied limits.
    // On any failure the caller must roll back and finish the entire operation, not reuse its journal.
    public function fanOut(array $files, array $metadata, int $destinations, int $byteBudget, int $reserve, ?float $deadline = null): array
    {
        if (!$this->journalWritable || $this->paths || $this->capacityLock || !$files || count($files) > 20
            || $destinations < 1 || $destinations > intdiv(LessonContentJournal::MAX_PATHS, count($files))
            || $byteBudget < 1 || $reserve < 1 || array_keys($files) !== array_keys($metadata)) {
            throw new RuntimeException('Private attachment plan exceeds internal bounds.');
        }
        $perDestination = 0;
        $maximum = intdiv($byteBudget, $destinations);
        foreach ($files as $index => $file) {
            $meta = $metadata[$index];
            $size = $file->getSize();
            if (!is_int($size) || $size < 0 || $size > $maximum - $perDestination
                || ($meta['size_bytes'] ?? null) !== $size
                || !preg_match('/^[a-f0-9]{64}$/D', $meta['sha256'] ?? '')
                || !preg_match('/^[a-z0-9]{1,10}$/D', $meta['extension'] ?? '')) {
                throw new RuntimeException('Invalid or over-budget private attachment plan.');
            }
            $perDestination += $size;
        }

        $lockPath = $this->directory('journals').DIRECTORY_SEPARATOR.'.fanout.lock';
        $this->safeFile($lockPath);
        $lock = @fopen($lockPath, 'c+b');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) fclose($lock);
            throw new RuntimeException('Another private attachment copy is running.');
        }
        $this->capacityLock = $lock;
        $this->copyDeadline = $deadline;
        $directory = $this->directory('files', true);
        $remaining = $perDestination * $destinations;
        $paths = [];
        for ($destination = 0; $destination < $destinations; $destination++) {
            foreach ($files as $index => $file) {
                $this->checkDeadline();
                $available = $this->availableBytes($directory);
                if ($available === false || $available < $reserve || $remaining > $available - $reserve) {
                    throw new RuntimeException('Insufficient private attachment storage.');
                }
                $meta = $metadata[$index];
                $path = $this->store($file, $meta['extension']);
                $target = $directory.DIRECTORY_SEPARATOR.basename($path);
                if (@hash_file('sha256', $target) !== $meta['sha256']) throw new RuntimeException('Private attachment checksum mismatch.');
                $this->checkDeadline();
                $paths[$destination][$index] = $path;
                $remaining -= $meta['size_bytes'];
            }
        }
        return $paths;
    }

    public function availableForPublication()
    {
        $dir = $this->directory('files') ?? dirname((string)config('filesystems.disks.lesson_content_private.root'));
        return $this->availableBytes($dir);
    }

    protected function availableBytes(string $directory)
    {
        return @disk_free_space($directory);
    }

    public function validPath($path)
    {
        return LessonContentJournal::legacyPath($path);
    }

    public function directory(string $name, bool $create = false): ?string
    {
        if (!in_array($name, ['journals', 'files', 'transfers'], true)) throw new RuntimeException('Invalid private directory.');
        $configured = config('filesystems.disks.'.self::DISK);
        if (($configured['driver'] ?? null) !== 'local' || empty($configured['root'])) {
            throw new RuntimeException('Private attachment storage requires a local disk.');
        }
        $root = rtrim($configured['root'], '/\\');
        if ($create && !is_dir($root)) @mkdir($root, 0700, true);
        $canonical = realpath($root);
        if (!$create && $canonical === false && !is_link($root) && $this->canList(dirname($root))) return null;
        if ($canonical === false || !$this->canList($canonical)) throw new RuntimeException('Private storage root is unavailable.');
        $directory = $canonical.DIRECTORY_SEPARATOR.$name;
        if ($create && !is_dir($directory) && !is_link($directory)) @mkdir($directory, 0700);
        clearstatcache(true, $directory);
        if (!file_exists($directory) && !is_link($directory) && !$create) return null;
        if (is_link($directory) || realpath($directory) !== $directory || !$this->canList($directory)) {
            throw new RuntimeException('Unsafe private attachment directory.');
        }
        return $directory;
    }

    private function canList(string $directory): bool
    {
        return is_dir($directory) && is_readable($directory) && (PHP_OS_FAMILY === 'Windows' || is_executable($directory));
    }

    public function safeFile(string $file): bool
    {
        clearstatcache(true, $file);
        if (is_link($file)) throw new RuntimeException('Unsafe private attachment file.');
        if (!file_exists($file)) return false;
        if (realpath($file) !== $file || !is_file($file)) throw new RuntimeException('Unsafe private attachment file.');
        return true;
    }

    public function finish(bool $committed)
    {
        if ($committed && $this->parentId === null && $this->bulkScope === null) $this->blocked = true;
        $committed = $committed && !$this->blocked;
        try {
            if ($this->journalWritable) {
                try { $this->record(['state'=>$this->blocked ? 'blocked' : ($committed ? ($this->bulkScope === 'stage' ? 'sealed' : 'committed') : 'uncertain')]); }
                catch (\Throwable $e) { /* Keep the original intents for review if finalization tears. */ }
            }
        } finally {
            if (is_resource($this->handle)) fclose($this->handle);
            // Failed bytes are not usable attachments and are never unlinked from the Web request.
            if ($this->journal && $this->bulkScope === null && ($committed || !$this->paths)) @unlink($this->journal);
            if (is_resource($this->capacityLock)) fclose($this->capacityLock);
            $this->journal = null;
            $this->journalWritable = false;
        }
    }

    public function paths()
    {
        return $this->paths;
    }

    public function journalName(): ?string
    {
        return $this->journal ? basename($this->journal) : null;
    }
}
