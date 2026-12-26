<?php

namespace App\Http\Controllers;

use App\Http\Requests\BindContractRequest;
use App\Http\Requests\CorrectContractRequest;
use App\Http\Requests\StoreCustomerRequest;
use App\Models\Customer;
use App\Services\AuditLogger;
use App\Services\CustomerService;
use App\Services\SubscriberLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request, SubscriberLookup $lookup): View
    {
        $this->authorize('viewAny', Customer::class);

        $search = $request->string('q')->trim()->toString();
        $lookupContract = $request->string('lookup_contract')->trim()->toString();

        $customers = Customer::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('contract_no', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $lookupName = $lookupContract !== '' ? $lookup->findName($lookupContract) : null;

        return view('customers.index', compact('customers', 'search', 'lookupContract', 'lookupName'));
    }

    public function store(
        StoreCustomerRequest $request,
        CustomerService $customerService,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $data = $request->validated();

        DB::transaction(function () use ($data, $request, $customerService, $auditLogger): void {
            $customer = Customer::create([
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $auditLogger->log(
                action: 'customer.created',
                auditable: $customer,
                newValues: ['name' => $customer->name, 'phone' => $customer->phone],
            );

            if (! empty($data['contract_no'])) {
                $customerService->bindContract($customer, $data['contract_no'], $request->user());
            }
        });

        return redirect()->route('customers.index')->with('status', 'تم حفظ بيانات العميل بنجاح.');
    }

    public function bindContract(
        BindContractRequest $request,
        Customer $customer,
        CustomerService $customerService,
    ): RedirectResponse {
        $customerService->bindContract($customer, $request->validated()['contract_no'], $request->user());

        return redirect()->route('customers.index')->with('status', 'تم ربط رقم العقد وتأكيد الاسم من منظومة المشتركين.');
    }

    public function correctContract(
        CorrectContractRequest $request,
        Customer $customer,
        CustomerService $customerService,
    ): RedirectResponse {
        $data = $request->validated();
        $customerService->correctContract($customer, $data['contract_no'], $data['reason'], $request->user());

        return redirect()->route('customers.index')->with('status', 'تم تصحيح رقم العقد وتسجيل السبب.');
    }
}
