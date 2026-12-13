<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;

class ApiRequest extends FormRequest {
    public function authorize(): bool { return true; }
    public function rules(): array {
        return match ($this->route()?->getName()) {
            'login' => ['email'=>'required|email','password'=>'required|string','device_name'=>'sometimes|string|max:100'],
            'tickets.index' => ['search'=>'sometimes|string|max:100','status'=>'sometimes|in:open,in_progress,resolved,closed,cancelled','priority'=>'sometimes|in:low,medium,high,critical','category_id'=>'sometimes|integer|exists:categories,id','sort'=>'sometimes|in:newest,oldest','per_page'=>'sometimes|integer|min:1|max:100'],
            'tickets.search' => ['search'=>'required|string|min:3|max:100'],
            'tickets.store' => ['category_id'=>'required|integer|exists:categories,id','title'=>'required|string|max:255','description'=>'required|string','priority'=>'required|in:low,medium,high,critical'],
            'tickets.update' => ['category_id'=>'sometimes|integer|exists:categories,id','title'=>'sometimes|string|max:255','description'=>'sometimes|string','priority'=>'sometimes|in:low,medium,high,critical'],
            'tickets.assign' => ['assigned_to'=>'required|integer|exists:users,id'],
            'tickets.status' => ['status'=>'required|in:in_progress,resolved,closed','verification_notes'=>'required_if:status,closed|nullable|string'],
            'tickets.cancel' => ['reason'=>'required|string|min:3|max:2000'],
            'tickets.logs.store' => ['notes'=>'required|string'],
            'tickets.resolution' => ['root_cause'=>'required|string','solution'=>'required|string','verification_notes'=>'nullable|string'],
            'articles.store' => ['ticket_id'=>'nullable|integer|exists:tickets,id','category_id'=>'nullable|integer|exists:categories,id','title'=>'required|string|max:255','problem'=>'required|string','checks'=>'nullable|string','solution'=>'required|string'],
            'categories.store' => ['name'=>'required|string|max:255|unique:categories,name','description'=>'nullable|string'],
            'categories.update' => ['name'=>'sometimes|string|max:255|unique:categories,name,'.$this->route('category')->id,'description'=>'nullable|string'],
            default => [],
        };
    }
}
