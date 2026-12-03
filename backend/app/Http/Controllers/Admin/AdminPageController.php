<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AdminPageController extends Controller
{
    use RespondsJson;

    public function index(Request $request)
    {
        $query = Page::query()->orderBy('slug');

        if ($request->filled('search')) {
            $term = '%'.$request->string('search').'%';
            $query->where(fn ($q) => $q->where('title', 'ilike', $term)->orWhere('slug', 'ilike', $term));
        }

        $paginator = $query->paginate(max(1, min($request->integer('per_page', 20), 100)));

        $data = collect($paginator->items())->map(fn (Page $p) => [
            'id' => $p->id,
            'slug' => $p->slug,
            'title' => $p->title,
            'body' => $p->body,
            'updated_at' => $p->updated_at?->toIso8601String(),
            'updated_by' => $p->updater?->name,
        ])->values()->all();

        return $this->paginated($data, $paginator);
    }

    public function show(int $id)
    {
        $page = Page::with('updater')->findOrFail($id);

        return $this->ok($this->resource($page));
    }

    public function store(Request $request)
    {
        $data = $this->validatePage($request);

        if (Page::where('slug', $data['slug'])->exists()) {
            return $this->fieldErrors(['slug' => ['Slug sudah dipakai.']]);
        }

        $page = Page::create($data + ['updated_by' => $request->user()->id]);

        return $this->ok($this->resource($page))->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $page = Page::findOrFail($id);
        $data = $this->validatePage($request, $page);

        $page->update($data + ['updated_by' => $request->user()->id]);

        return $this->ok($this->resource($page->fresh('updater')));
    }

    public function destroy(int $id)
    {
        Page::findOrFail($id)->delete();

        return response()->noContent();
    }

    protected function validatePage(Request $request, ?Page $ignore = null): array
    {
        return $request->validate([
            'slug' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::unique('pages', 'slug')
                ->ignore($ignore?->id)],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string'],
        ]);
    }

    protected function resource(Page $p): array
    {
        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'title' => $p->title,
            'body' => $p->body,
            'updated_at' => $p->updated_at?->toIso8601String(),
            'updated_by' => $p->updater?->name,
        ];
    }
}
