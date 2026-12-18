<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Platform-administrator feedback inbox. Every action is policy-gated. */
class PlatformFeedbackController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Feedback::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(array_keys(config('feedback.categories')))],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'status' => ['nullable', Rule::in(config('feedback.statuses'))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Feedback::query();

        if (filled($filters['q'] ?? null)) {
            $term = '%'.addcslashes(mb_strtolower($filters['q']), '%_\\').'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(message) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$term]);
            });
        }
        foreach (['category', 'rating', 'status'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where($field, $filters[$field]);
            }
        }

        $page = $query->orderByDesc('id')->paginate(15);

        $items = collect($page->items())->map(fn (Feedback $f) => [
            'id' => $f->id,
            'name' => $f->name,
            'email' => $f->email,
            'registered_user' => $f->user_id !== null,
            'rating' => $f->rating,
            'category' => $f->category,
            'category_label' => config('feedback.categories')[$f->category] ?? $f->category,
            'message' => $f->message,
            'status' => $f->status,
            'created_at' => $f->created_at?->toIso8601String(),
        ])->values();

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
            'stats' => $this->stats(),
        ]);
    }

    public function update(Request $request, Feedback $feedback): JsonResponse
    {
        Gate::authorize('update', $feedback);

        $data = $request->validate([
            'status' => ['required', Rule::in(config('feedback.statuses'))],
        ]);

        $feedback->status = $data['status'];
        $feedback->save();

        return response()->json([
            'id' => $feedback->id,
            'status' => $feedback->status,
            'stats' => $this->stats(),
        ]);
    }

    /** Global figures, independent of the table filters. */
    private function stats(): array
    {
        $ratings = Feedback::query()->selectRaw('rating, COUNT(*) as c')
            ->groupBy('rating')->pluck('c', 'rating');
        $categories = Feedback::query()->selectRaw('category, COUNT(*) as c')
            ->groupBy('category')->pluck('c', 'category');

        $total = (int) Feedback::count();

        return [
            'total' => $total,
            'average_rating' => $total ? round((float) Feedback::avg('rating'), 2) : null,
            'new' => (int) Feedback::where('status', 'new')->count(),
            'ratings' => collect(range(5, 1))->map(fn ($r) => [
                'rating' => $r, 'count' => (int) ($ratings[$r] ?? 0),
            ])->values(),
            'categories' => collect(config('feedback.categories'))->map(fn ($label, $key) => [
                'key' => $key, 'label' => $label, 'count' => (int) ($categories[$key] ?? 0),
            ])->values(),
        ];
    }
}
