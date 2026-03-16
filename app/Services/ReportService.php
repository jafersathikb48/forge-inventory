<?php

namespace App\Services;

use App\Models\Material;
use App\Models\Order;
use App\Models\Report;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReportService
{
    public function generateDaily(string $dateYmd, ?int $generatedByUserId = null, bool $sendTelegram = true): Report
    {
        $start = \Carbon\Carbon::createFromFormat('Y-m-d', $dateYmd)->startOfDay();
        $end   = \Carbon\Carbon::createFromFormat('Y-m-d', $dateYmd)->endOfDay();

        $orders = Order::with(['user', 'items.product'])
            ->whereBetween('placed_at', [$start, $end])
            ->orderBy('placed_at')
            ->get();

        $ordersByStatus = [
            'Received' => $orders->where('status', 'Received')->values(),
            'In Progress' => $orders->where('status', 'In Progress')->values(),
            'Completed' => $orders->where('status', 'Completed')->values(),
            'Dispatched' => $orders->where('status', 'Dispatched')->values(),
        ];

        $materials = Material::with('unit')
            ->orderByRaw('(stock <= threshold) DESC')
            ->orderBy('name')
            ->get();

        $lowMaterials = $materials->filter(fn($m) => (float)$m->stock <= (float)$m->threshold)->values();

        $pdf = Pdf::loadView('reports.pdf.daily', [
            'dateYmd' => $dateYmd,
            'ordersByStatus' => $ordersByStatus,
            'materials' => $materials,
            'lowMaterials' => $lowMaterials,
        ])->setPaper('a4', 'portrait');

        $disk = $this->disk();
        $filename = "daily-report-{$dateYmd}.pdf";
        $folder = "reports/{$dateYmd}";
        $relativePath = "{$folder}/{$filename}";

        Storage::disk($disk)->makeDirectory($folder);
        Storage::disk($disk)->put($relativePath, $pdf->output());

        $absolutePath = Storage::disk($disk)->path($relativePath);

        $report = DB::transaction(function () use ($dateYmd, $generatedByUserId, $relativePath) {
            $existing = Report::where('report_date', $dateYmd)->first();
            if ($existing) {
                $existing->file_path = $relativePath;
                $existing->generated_by = $generatedByUserId;
                $existing->save();
                return $existing;
            }

            return Report::create([
                'report_date' => $dateYmd,
                'file_path' => $relativePath,
                'generated_by' => $generatedByUserId,
            ]);
        });

        if ($sendTelegram) {
            $this->sendToTelegramAdmins($absolutePath, $dateYmd);
        }

        return $report;
    }

    /**
     * Name of the disk that stores generated reports.
     */
    public function disk(): string
    {
        return config('inventory.reports.disk', 'local');
    }

    /**
     * Find the disk that holds a stored report file. Reports created by earlier
     * versions lived on the legacy public disk, so it is checked as a fallback.
     */
    public function locateDisk(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $candidates = array_unique(array_filter([
            $this->disk(),
            config('inventory.reports.legacy_disk'),
        ]));

        foreach ($candidates as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    /**
     * Delete reports (database rows and files) older than the retention period.
     */
    public function purgeExpired(?int $months = null): int
    {
        $months ??= (int) config('inventory.reports.retention_months', 6);

        $cutoffDate = now()->subMonths($months)->startOfDay();
        $oldReports = Report::where('report_date', '<', $cutoffDate->toDateString())->get();

        $deleted = 0;

        foreach ($oldReports as $r) {
            $disk = $this->locateDisk($r->file_path);

            if ($disk) {
                Storage::disk($disk)->delete($r->file_path);

                $dir = dirname($r->file_path);
                try {
                    if (count(Storage::disk($disk)->files($dir)) === 0) {
                        Storage::disk($disk)->deleteDirectory($dir);
                    }
                } catch (\Throwable $e) {
                    // Directory cleanup is best effort
                }
            }

            $r->delete();
            $deleted++;
        }

        return $deleted;
    }

    private function sendToTelegramAdmins(string $fileAbsolutePath, string $dateYmd): void
    {
        $telegram = app(TelegramService::class);

        $caption = "<b>Daily Report</b>\nDate: <b>{$dateYmd}</b>";

        $recipients = User::role(['Admin', 'Super Admin'])->get();
        foreach ($recipients as $u) {
            if ($u->telegram_chat_id) {
                $telegram->sendDocument($u->telegram_chat_id, $fileAbsolutePath, $caption);
            }
        }
    }
}
