<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Support\AttendanceQr;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceController extends Controller
{
    public function today(Request $request)
    {
        $records = Attendance::where('user_id', $request->user()->id)
            ->where('status', 'diterima')
            ->whereDate('recorded_at', today())
            ->orderBy('recorded_at')
            ->get()
            ->map(fn (Attendance $a) => [
                'type'     => $a->type,
                'time'     => $a->recorded_at->format('H:i:s'),
                'distance' => (int) round($a->distance),
            ]);

        return response()->json([
            'records' => $records,
            'office'  => [
                'latitude'  => config('attendance.office_lat'),
                'longitude' => config('attendance.office_lng'),
                'radius'    => config('attendance.radius'),
            ],
        ]);
    }

    public function history(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $month = $request->query('month') ?: now()->format('Y-m');
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end   = $start->copy()->endOfMonth();

        $grouped = Attendance::where('user_id', $request->user()->id)
            ->where('status', 'diterima')
            ->whereBetween('recorded_at', [$start, $end])
            ->orderBy('recorded_at')
            ->get()
            ->groupBy(fn (Attendance $a) => $a->recorded_at->format('Y-m-d'));

        $summary = ['hadir' => 0, 'tepat_waktu' => 0, 'terlambat' => 0, 'menit_kerja' => 0];
        $days = [];

        foreach ($grouped as $date => $items) {
            $masuk  = $items->firstWhere('type', 'masuk');
            $pulang = $items->firstWhere('type', 'pulang');
            if (! $masuk) {
                continue;
            }

            $limit = Carbon::parse($date.' '.config('attendance.work_start'))
                ->addMinutes((int) config('attendance.late_tolerance'));
            $late  = $masuk->recorded_at->gt($limit);

            $minutes = $pulang
                ? (int) floor(abs($masuk->recorded_at->diffInMinutes($pulang->recorded_at)))
                : null;

            $summary['hadir']++;
            $summary[$late ? 'terlambat' : 'tepat_waktu']++;
            $summary['menit_kerja'] += $minutes ?? 0;

            $days[] = [
                'date'   => $date,
                'masuk'  => $masuk->recorded_at->format('H:i'),
                'pulang' => $pulang?->recorded_at->format('H:i'),
                'menit'  => $minutes,
                'status' => $late ? 'terlambat' : 'tepat_waktu',
            ];
        }

        usort($days, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return response()->json([
            'month'    => $month,
            'summary'  => $summary,
            'days'     => $days,
            'schedule' => [
                'start' => config('attendance.work_start'),
                'end'   => config('attendance.work_end'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'type'      => ['required', 'in:masuk,pulang'],
            'latitude'  => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy'  => ['nullable', 'numeric'],
            'is_mocked' => ['required', 'boolean'],
            'is_rooted'   => ['nullable', 'boolean'],
            'is_emulator' => ['nullable', 'boolean'],
            'dev_mode'    => ['nullable', 'boolean'],
            'qr_code'     => ['nullable', 'string', 'max:100'],
            'device_id' => ['required', 'string'],
        ]);

        $distance = $this->distanceMeters(
            (float) $data['latitude'],
            (float) $data['longitude'],
            (float) config('attendance.office_lat'),
            (float) config('attendance.office_lng'),
        );
        $radius      = (int) config('attendance.radius');
        $maxAccuracy = (int) config('attendance.max_accuracy');

        if ($user->device_id !== $data['device_id']) {
            return $this->reject($user, $data, $distance,
                'Perangkat tidak sesuai dengan yang terdaftar.', 403);
        }

        if ($data['is_mocked'] && ! config('attendance.allow_mock')) {
            return $this->reject($user, $data, $distance,
                'Lokasi palsu terdeteksi. Nonaktifkan aplikasi lokasi palsu.');
        }

        $flags = $this->flagsOf($data);

        if ($flags['is_rooted'] && config('attendance.block_rooted')) {
            return $this->reject($user, $data, $distance,
                'Perangkat ter-root terdeteksi. Absen tidak diizinkan.');
        }
        if ($flags['is_emulator'] && config('attendance.block_emulator')) {
            return $this->reject($user, $data, $distance,
                'Emulator tidak diizinkan untuk absensi. Gunakan HP asli.');
        }
        if ($flags['dev_mode'] && config('attendance.block_dev_mode')) {
            return $this->reject($user, $data, $distance,
                'Matikan Opsi Pengembang di HP Anda, lalu coba lagi.');
        }

        $qrVerified = AttendanceQr::valid((string) ($data['qr_code'] ?? ''));

        if (config('attendance.require_qr') && ! $qrVerified) {
            return $this->reject($user, $data, $distance,
                'QR tidak valid atau sudah kedaluwarsa. Pindai QR yang sedang tampil di layar kantor.');
        }

        if (isset($data['accuracy']) && $data['accuracy'] > $maxAccuracy) {
            return $this->reject($user, $data, $distance,
                'Akurasi GPS kurang baik (sekitar '.round($data['accuracy']).' m). '
                .'Pindah ke area terbuka lalu coba lagi.');
        }

        if ($distance > $radius) {
            return $this->reject($user, $data, $distance,
                'Anda berada '.round($distance).' m dari kantor. Maksimal '.$radius.' m.');
        }

        $types = Attendance::where('user_id', $user->id)
            ->where('status', 'diterima')
            ->whereDate('recorded_at', today())
            ->pluck('type');

        if ($data['type'] === 'masuk' && $types->contains('masuk')) {
            return response()->json(['message' => 'Anda sudah absen masuk hari ini.'], 422);
        }
        if ($data['type'] === 'pulang' && ! $types->contains('masuk')) {
            return response()->json(['message' => 'Anda belum absen masuk hari ini.'], 422);
        }
        if ($data['type'] === 'pulang' && $types->contains('pulang')) {
            return response()->json(['message' => 'Anda sudah absen pulang hari ini.'], 422);
        }

        $attendance = Attendance::create([
            'user_id'     => $user->id,
            'type'        => $data['type'],
            'recorded_at' => now(), // waktu dari server
            'latitude'    => $data['latitude'],
            'longitude'   => $data['longitude'],
            'accuracy'    => $data['accuracy'] ?? null,
            'distance'    => $distance,
            'is_mocked'   => $data['is_mocked'],
            ...$this->flagsOf($data),
            'device_id'   => $data['device_id'],
            'status'      => 'diterima',
            'qr_verified' => $qrVerified,
        ]);

        return response()->json([
            'message'  => 'Absen '.$data['type'].' berhasil pukul '
                .$attendance->recorded_at->format('H:i').'.',
            'distance' => (int) round($distance),
        ], 201);
    }

    private function reject($user, array $data, float $distance, string $message, int $status = 422)
    {
        Attendance::create([
            'user_id'     => $user->id,
            'type'        => $data['type'],
            'recorded_at' => now(),
            'latitude'    => $data['latitude'],
            'longitude'   => $data['longitude'],
            'accuracy'    => $data['accuracy'] ?? null,
            'distance'    => $distance,
            'is_mocked'   => $data['is_mocked'],
            ...$this->flagsOf($data),
            'device_id'   => $data['device_id'],
            'status'      => 'ditolak',
            'note'        => $message,
        ]);

        return response()->json(['message' => $message], $status);
    }

    private function flagsOf(array $data): array
    {
        return [
            'is_rooted'   => (bool) ($data['is_rooted'] ?? false),
            'is_emulator' => (bool) ($data['is_emulator'] ?? false),
            'dev_mode'    => (bool) ($data['dev_mode'] ?? false),
        ];
    }

    private function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371000;
        $dLat  = deg2rad($lat2 - $lat1);
        $dLng  = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earth * atan2(sqrt($a), sqrt(1 - $a));
    }
}