<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ReportPurchase;

class PurchaseController extends Controller
{
    use \App\Http\Controllers\Admin\Concerns\StreamsCsv;
    use \App\Http\Controllers\Admin\Concerns\ManagesEnquiries;

    /**
     * Display a listing of the purchases.
     */
    public function index(Request $request)
    {
        $query = ReportPurchase::with(['reportDetail:id,title', 'pricing:id,title,cost'])->latest();

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', '%' . $search . '%')
                  ->orWhere('business_email', 'like', '%' . $search . '%')
                  ->orWhere('company_name', 'like', '%' . $search . '%');
            });
        }

        $this->applyDateAndStatusFilters($query, $request, 'report_purchases');

        if ($request->boolean('export')) {
            return $this->streamCsv('purchases', $query, [
                'Name' => 'full_name', 'Email' => 'business_email', 'Phone' => 'phone_number', 'Company' => 'company_name',
                'Country' => 'country', 'Report' => 'reportDetail.title', 'Plan' => 'pricing.title',
                'Payment Status' => 'payment_status', 'PayPal Order' => 'paypal_order_id',
                'Date' => fn ($r) => $r->created_at?->format('Y-m-d H:i'),
            ]);
        }

        $purchases = $query->paginate(20);
        return view('admin.purchases.index', compact('purchases'));
    }

    /**
     * Remove the specified purchase from storage.
     */
    public function destroy($id)
    {
        $purchase = ReportPurchase::findOrFail($id);
        $purchase->delete();
        return redirect()->back()->with('success', 'Purchase record deleted successfully.');
    }
    public function bulkDestroy(Request $request)
    {
        return $this->bulkDelete(\App\Models\ReportPurchase::class, $request);
    }
}
