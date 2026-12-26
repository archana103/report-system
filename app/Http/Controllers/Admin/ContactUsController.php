<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\ContactUs;

class ContactUsController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\StreamsCsv;
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    public function index(Request $request)
    {
        $query = ContactUs::query();

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('full_name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%')
                  ->orWhere('phone', 'like', '%' . $search . '%')
                  ->orWhere('company_name', 'like', '%' . $search . '%')
                  ->orWhere('country', 'like', '%' . $search . '%');
            });
        }

        $this->applyDateAndStatusFilters($query, $request, 'contact_us');
        $query->orderBy('created_at', 'desc');

        if ($request->boolean('export')) {
            return $this->streamCsv('contact-us', $query, [
                'Full Name' => 'full_name', 'Email' => 'email', 'Phone' => 'phone', 'Country' => 'country',
                'Company' => 'company_name', 'Message' => 'specific_research_requirement',
                'Submitted At' => fn ($r) => $r->created_at?->format('Y-m-d H:i'),
            ]);
        }

        $contacts = $query->paginate(20);

        return view('admin.contact_us.index', compact('contacts'));
    }

    public function destroy($id)
    {
        ContactUs::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Contact submission deleted successfully!');
    }
    public function updateStatus(Request $request, $id)
    {
        return $this->changeStatus(\App\Models\ContactUs::class, $id, $request);
    }

    public function bulkDestroy(Request $request)
    {
        return $this->bulkDelete(\App\Models\ContactUs::class, $request);
    }

    public function bulkStatus(Request $request)
    {
        return $this->bulkChangeStatus(\App\Models\ContactUs::class, $request);
    }
}
