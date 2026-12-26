<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\BlogRequest;

class BlogRequestController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\StreamsCsv;
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    public function index(Request $request)
    {
        $query = BlogRequest::with('blog');

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('full_name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%')
                  ->orWhere('phone', 'like', '%' . $search . '%')
                  ->orWhere('company_name', 'like', '%' . $search . '%')
                  ->orWhere('country', 'like', '%' . $search . '%')
                  ->orWhereHas('blog', function($q2) use ($search) {
                      $q2->where('title', 'like', '%' . $search . '%');
                  });
            });
        }

        $this->applyDateAndStatusFilters($query, $request, 'blog_requests');
        $query->orderBy('created_at', 'desc');

        if ($request->boolean('export')) {
            return $this->streamCsv('blog-requests', $query, [
                'Name' => 'full_name', 'Email' => 'email', 'Phone' => 'phone', 'Company' => 'company_name',
                'Country' => 'country', 'Usage' => 'usage', 'Blog' => 'blog.title',
                'Submitted At' => fn ($r) => $r->created_at?->format('Y-m-d H:i'),
            ]);
        }

        $requests = $query->paginate(20);

        return view('admin.blog_requests.index', compact('requests'));
    }

    public function destroy($id)
    {
        $blogRequest = BlogRequest::findOrFail($id);
        $blogRequest->delete();

        return redirect()->back()->with('success', 'Blog Request deleted successfully!');
    }
    public function updateStatus(Request $request, $id)
    {
        return $this->changeStatus(\App\Models\BlogRequest::class, $id, $request);
    }

    public function bulkDestroy(Request $request)
    {
        return $this->bulkDelete(\App\Models\BlogRequest::class, $request);
    }

    public function bulkStatus(Request $request)
    {
        return $this->bulkChangeStatus(\App\Models\BlogRequest::class, $request);
    }
}
