<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Tutorial;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

/**
 * Video tutorial internal panel admin — diunggah, ditonton (modal player),
 * dan dihapus dari halaman Tutorial.
 */
class AdminTutorialController extends Controller
{
    use RespondsJson;

    public function index()
    {
        $items = Tutorial::orderByDesc('created_at')->get()->map(fn (Tutorial $t) => [
            'id' => $t->id,
            'title' => $t->title,
            'note' => $t->note,
            'url' => $t->url(),
            'size_kb' => (int) $t->size_kb,
            'created_at' => $t->created_at->toIso8601String(),
        ]);

        return $this->ok($items);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'mimes:mp4,webm,mov,ogg', 'max:102400'],
        ], [
            'file.mimes' => 'Format video harus MP4, WebM, MOV, atau OGG.',
            'file.max' => 'Ukuran video maksimal 100 MB.',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'mp4');
        $path = $file->storeAs('tutorials', 'vid-'.uniqid().'.'.$ext, 'public');

        if ($path === false) {
            return $this->fail('Gagal menyimpan video.', 500);
        }

        $tutorial = Tutorial::create([
            'title' => $data['title'],
            'note' => $data['note'] ?? null,
            'video_path' => $path,
            'size_kb' => (int) round($file->getSize() / 1024),
        ]);

        return $this->ok($this->shape($tutorial));
    }

    /** PATCH — ubah judul/keterangan tanpa mengunggah ulang video. */
    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $tutorial = Tutorial::findOrFail($id);
        $tutorial->update($data);

        return $this->ok($this->shape($tutorial->fresh()));
    }

    public function destroy(int $id)
    {
        $tutorial = Tutorial::findOrFail($id);

        if (Storage::disk('public')->exists($tutorial->video_path)) {
            Storage::disk('public')->delete($tutorial->video_path);
        }
        $tutorial->delete();

        return $this->ok(['deleted' => true]);
    }

    private function shape(Tutorial $t): array
    {
        return [
            'id' => $t->id,
            'title' => $t->title,
            'note' => $t->note,
            'url' => $t->url(),
            'size_kb' => (int) $t->size_kb,
            'created_at' => $t->created_at->toIso8601String(),
        ];
    }
}
