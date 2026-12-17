<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index()
    {
        return view('admin.categories', ['categories' => Category::withCount('polls')->orderBy('title')->get()]);
    }

    public function store(CategoryRequest $request)
    {
        return $this->save($request, new Category);
    }

    public function update(CategoryRequest $request, Category $category)
    {
        return $this->save($request, $category);
    }

    public function destroy(Category $category)
    {
        $count = DB::transaction(function () use ($category) {
            $category = Category::lockForUpdate()->findOrFail($category->id);
            $count = $category->polls()->withTrashed()->count();
            if ($count === 0) {
                $category->delete();
            }

            return $count;
        }, 3);

        return $count
            ? back()->with('error', "Категорию нельзя удалить. Количество опросов: {$count}.")
            : back()->with('notice', 'Категория удалена.');
    }

    private function save(CategoryRequest $request, Category $category)
    {
        try {
            DB::transaction(fn () => $category->fill($request->validated())->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => 'Категория с таким названием уже существует.']);
        }

        return back()->with('notice', 'Категория сохранена.');
    }
}
