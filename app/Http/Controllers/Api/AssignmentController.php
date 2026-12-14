<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityPhoto;
use App\Models\Assignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AssignmentController extends Controller
{
    public function index(Request $request)
    {
        $items = Assignment::where('user_id', $request->user()->id)
            ->withCount('photos')
            ->orderByRaw("case status when 'berjalan' then 0 when 'direncanakan' then 1 else 2 end")
            ->orderByDesc('scheduled_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Assignment $a) => $this->format($a));

        return response()->json(['assignments' => $items]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'title'          => ['required', 'string', 'min:5', 'max:150'],
            'description'    => ['nullable', 'string', 'max:1000'],
            'location_name'  => ['nullable', 'string', 'max:150'],
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_now'      => ['nullable', 'boolean'],
        ]);

        $startNow = (bool) ($data['start_now'] ?? false);

        if ($startNow) {
            if ($data['scheduled_date'] !== today()->format('Y-m-d')) {
                return response()->json([
                    'message' => 'Penugasan yang dimulai sekarang harus bertanggal hari ini.',
                ], 422);
            }
            if ($this->hasRunning($user->id)) {
                return response()->json([
                    'message' => 'Selesaikan penugasan yang sedang berjalan terlebih dahulu.',
                ], 422);
            }
        }

        $assignment = Assignment::create([
            'user_id'        => $user->id,
            'title'          => $data['title'],
            'description'    => $data['description'] ?? null,
            'location_name'  => $data['location_name'] ?? null,
            'scheduled_date' => $data['scheduled_date'],
            'status'         => $startNow ? 'berjalan' : 'direncanakan',
            'started_at'     => $startNow ? now() : null,
        ]);

        return response()->json([
            'message'    => $startNow ? 'Penugasan dimulai.' : 'Penugasan dibuat.',
            'assignment' => $this->format($assignment->loadCount('photos')),
        ], 201);
    }

    public function show(Request $request, Assignment $assignment)
    {
        $this->owned($request, $assignment);

        $assignment->loadCount('photos');
        $photos = $assignment->photos()
            ->orderBy('captured_at')
            ->get()
            ->map(fn (ActivityPhoto $p) => $this->formatPhoto($p));

        return response()->json([
            'assignment' => $this->format($assignment),
            'photos'     => $photos,
        ]);
    }

    public function updateStatus(Request $request, Assignment $assignment)
    {
        $this->owned($request, $assignment);

        $data = $request->validate([
            'status' => ['required', 'in:berjalan,selesai'],
        ]);

        if ($data['status'] === 'berjalan') {
            if ($assignment->status !== 'direncanakan') {
                return response()->json(['message' => 'Penugasan ini tidak dapat dimulai.'], 422);
            }
            if ($assignment->scheduled_date->gt(today())) {
                return response()->json([
                    'message' => 'Penugasan ini dijadwalkan untuk tanggal berikutnya.',
                ], 422);
            }
            if ($this->hasRunning($request->user()->id)) {
                return response()->json([
                    'message' => 'Selesaikan penugasan yang sedang berjalan terlebih dahulu.',
                ], 422);
            }

            $assignment->update(['status' => 'berjalan', 'started_at' => now()]);

            return response()->json(['message' => 'Penugasan dimulai.']);
        }

        if ($assignment->status !== 'berjalan') {
            return response()->json([
                'message' => 'Hanya penugasan yang sedang berjalan yang dapat diselesaikan.',
            ], 422);
        }
        if ($assignment->photos()->count() < 1) {
            return response()->json([
                'message' => 'Unggah minimal satu foto bukti sebelum menyelesaikan penugasan.',
            ], 422);
        }

        $assignment->update(['status' => 'selesai', 'finished_at' => now()]);

        return response()->json(['message' => 'Penugasan diselesaikan.']);
    }

    public function storePhoto(Request $request, Assignment $assignment)
    {
        $this->owned($request, $assignment);
        $user = $request->user();

        if ($assignment->status !== 'berjalan') {
            return response()->json([
                'message' => 'Mulai penugasan terlebih dahulu sebelum mengunggah foto bukti.',
            ], 422);
        }

        $data = $request->validate([
            'photo'       => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
            'latitude'    => ['required', 'numeric', 'between:-90,90'],
            'longitude'   => ['required', 'numeric', 'between:-180,180'],
            'accuracy'    => ['nullable', 'numeric'],
            'is_mocked'   => ['required', 'boolean'],
            'is_rooted'   => ['nullable', 'boolean'],
            'is_emulator' => ['nullable', 'boolean'],
            'dev_mode'    => ['nullable', 'boolean'],
            'device_id'   => ['required', 'string'],
            'place_name'  => ['nullable', 'string', 'max:255'],
            'caption'     => ['nullable', 'string', 'max:255'],
            'client_time' => ['nullable', 'string', 'max:40'],
        ]);

        if ($error = $this->securityError($user, $data)) {
            return response()->json(['message' => $error[0]], $error[1]);
        }

        $path = $request->file('photo')->store('evidence/'.now()->format('Y/m'), 'local');

        $flag = fn (string $key) => filter_var($data[$key] ?? false, FILTER_VALIDATE_BOOLEAN);

        $photo = ActivityPhoto::create([
            'assignment_id' => $assignment->id,
            'user_id'       => $user->id,
            'path'          => $path,
            'caption'       => $data['caption'] ?? null,
            'place_name'    => $data['place_name'] ?? null,
            'latitude'      => $data['latitude'],
            'longitude'     => $data['longitude'],
            'accuracy'      => $data['accuracy'] ?? null,
            'is_mocked'     => $flag('is_mocked'),
            'is_rooted'     => $flag('is_rooted'),
            'is_emulator'   => $flag('is_emulator'),
            'dev_mode'      => $flag('dev_mode'),
            'device_id'     => $data['device_id'],
            'client_time'   => $data['client_time'] ?? null,
            'captured_at'   => now(),
        ]);

        return response()->json([
            'message' => 'Bukti foto tersimpan pukul '.$photo->captured_at->format('H:i:s').'.',
            'photo'   => $this->formatPhoto($photo),
        ], 201);
    }

    public function photo(Request $request, ActivityPhoto $photo)
{
    abort_unless($photo->user_id === $request->user()->id, 404);

    /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
    $disk = Storage::disk('local');

    abort_unless($disk->exists($photo->path), 404);

    return $disk->response($photo->path);
}

    private function owned(Request $request, Assignment $assignment): void
    {
        abort_unless($assignment->user_id === $request->user()->id, 404);
    }

    private function hasRunning(int $userId): bool
    {
        return Assignment::where('user_id', $userId)->where('status', 'berjalan')->exists();
    }

    private function securityError($user, array $d): ?array
    {
        $flag = fn (string $key) => filter_var($d[$key] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($user->device_id !== $d['device_id']) {
            return ['Perangkat tidak sesuai dengan yang terdaftar.', 403];
        }
        if ($flag('is_mocked') && ! config('attendance.allow_mock')) {
            return ['Lokasi palsu terdeteksi. Nonaktifkan aplikasi lokasi palsu.', 422];
        }
        if ($flag('is_rooted') && config('attendance.block_rooted')) {
            return ['Perangkat ter-root terdeteksi. Unggah foto tidak diizinkan.', 422];
        }
        if ($flag('is_emulator') && config('attendance.block_emulator')) {
            return ['Emulator tidak diizinkan. Gunakan HP asli.', 422];
        }
        if ($flag('dev_mode') && config('attendance.block_dev_mode')) {
            return ['Matikan Opsi Pengembang di HP Anda, lalu coba lagi.', 422];
        }

        return null;
    }

    private function format(Assignment $a): array
    {
        return [
            'id'             => $a->id,
            'title'          => $a->title,
            'description'    => $a->description,
            'location_name'  => $a->location_name,
            'scheduled_date' => $a->scheduled_date->format('Y-m-d'),
            'status'         => $a->status,
            'started_at'     => $a->started_at?->format('H:i'),
            'finished_at'    => $a->finished_at?->format('H:i'),
            'photos_count'   => $a->photos_count ?? $a->photos()->count(),
        ];
    }

    private function formatPhoto(ActivityPhoto $p): array
    {
        return [
            'id'         => $p->id,
            'caption'    => $p->caption,
            'place_name' => $p->place_name,
            'latitude'   => round((float) $p->latitude, 6),
            'longitude'  => round((float) $p->longitude, 6),
            'accuracy'   => $p->accuracy,
            'date'       => $p->captured_at->format('Y-m-d'),
            'time'       => $p->captured_at->format('H:i:s'),
        ];
    }
}