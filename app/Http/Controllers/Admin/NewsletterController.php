<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Newsletter;

class NewsletterController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\StreamsCsv;
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Newsletter::query();

        if ($request->has('search') && $request->search != '') {
            $query->where('email', 'like', '%' . $request->search . '%');
        }

        $this->applyDateAndStatusFilters($query, $request, 'newsletters');
        $query->latest();

        if ($request->boolean('export')) {
            return $this->streamCsv('newsletter-subscribers', $query, [
                'Email' => 'email',
                'Subscribed At' => fn ($r) => $r->created_at?->format('Y-m-d H:i'),
            ]);
        }

        $newsletters = $query->paginate(20);
        return view('admin.newsletters.index', compact('newsletters'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $newsletter = Newsletter::findOrFail($id);
            $newsletter->delete();
            return redirect()->back()->with('success', 'Subscriber removed successfully');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Unable to remove subscriber');
        }
    }
    public function bulkDestroy(Request $request)
    {
        return $this->bulkDelete(\App\Models\Newsletter::class, $request);
    }
}
