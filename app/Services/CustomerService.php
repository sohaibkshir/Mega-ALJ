<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function __construct(
        private readonly SubscriberLookup $subscriberLookup,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function bindContract(Customer $customer, string $contractNo, User $actor): Customer
    {
        if ($customer->contract_no !== null) {
            $this->fail('رقم العقد مربوط مسبقاً ولا يمكن تعديله إلا بتصحيح من المدير العام.');
        }

        $subscriberName = $this->verifySubscriberName($contractNo);

        return DB::transaction(function () use ($customer, $contractNo, $subscriberName, $actor): Customer {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            $locked->update([
                'name' => $subscriberName,
                'contract_no' => $contractNo,
                'contract_locked_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'customer.contract_bound',
                auditable: $locked,
                newValues: ['contract_no' => $contractNo, 'name' => $subscriberName],
                userId: $actor->id,
            );

            return $locked->fresh();
        });
    }

    public function correctContract(Customer $customer, string $newContractNo, string $reason, User $actor): Customer
    {
        if ($customer->contract_no === null) {
            $this->fail('لا يوجد رقم عقد مربوط لتصحيحه.');
        }

        $subscriberName = $this->verifySubscriberName($newContractNo);

        return DB::transaction(function () use ($customer, $newContractNo, $subscriberName, $reason, $actor): Customer {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $oldValues = [
                'contract_no' => $locked->contract_no,
                'name' => $locked->name,
            ];

            $locked->update([
                'name' => $subscriberName,
                'contract_no' => $newContractNo,
                'contract_locked_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'customer.contract_corrected',
                auditable: $locked,
                oldValues: $oldValues,
                newValues: ['contract_no' => $newContractNo, 'name' => $subscriberName],
                reason: $reason,
                userId: $actor->id,
            );

            return $locked->fresh();
        });
    }

    private function verifySubscriberName(string $contractNo): string
    {
        $name = $this->subscriberLookup->findName($contractNo);
        if (! $name) {
            $this->fail('رقم العقد غير موجود في منظومة المشتركين.');
        }

        return $name;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['contract_no' => $message]);
    }
}
