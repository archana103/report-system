<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\RequestForm;

class RequestFormController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\StreamsCsv;
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    public function index(Request $request)
    {
        $query = RequestForm::query();

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%')
                  ->orWhere('phone', 'like', '%' . $search . '%')
                  ->orWhere('subject', 'like', '%' . $search . '%');
            });
        }

        $this->applyDateAndStatusFilters($query, $request, 'request_forms');
        $query->orderBy('created_at', 'desc');

        if ($request->boolean('export')) {
            return $this->streamCsv('request-forms', $query, [
                'Name' => 'name', 'Email' => 'email', 'Usage' => 'usage', 'Phone' => 'phone', 'Report' => 'report_name',
                'Subject' => 'subject', 'Requirement' => 'specific_research_requirement',
                'Submitted At' => fn ($r) => $r->created_at?->format('Y-m-d H:i'),
            ]);
        }

        $requests = $query->paginate(20);

        return view('admin.request_forms.index', compact('requests'));
    }

    public function destroy($id)
    {
        $requestForm = RequestForm::findOrFail($id);
        $requestForm->delete();

        return redirect()->back()->with('success', 'Request Form submission deleted successfully!');
    }
    public function updateStatus(Request $request, $id)
    {
        return $this->changeStatus(\App\Models\RequestForm::class, $id, $request);
    }

    public function bulkDestroy(Request $request)
    {
        return $this->bulkDelete(\App\Models\RequestForm::class, $request);
    }

    public function bulkStatus(Request $request)
    {
        return $this->bulkChangeStatus(\App\Models\RequestForm::class, $request);
    }
}
