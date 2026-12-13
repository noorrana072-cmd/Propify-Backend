<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class GenerateMonthlyRent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rent:generate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically generate monthly rent payments for active leases';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $today = Carbon::now();
        $dayOfMonth = $today->day;
        $currentMonth = $today->month;
        $currentYear = $today->year;

        // 1. Find all active leases where the rent_due_day is TODAY
        $leases = DB::table('leases')
            ->where('status', 'active')
            ->where('rent_due_day', $dayOfMonth)
            ->get();

        $count = 0;

        foreach ($leases as $lease) {
            // 2. Check if a payment already exists for this specific month and year
            // We look for any record in the same month/year for this lease
            $exists = DB::table('rent_payments')
                ->where('lease_id', $lease->id)
                ->whereMonth('payment_date', $currentMonth)
                ->whereYear('payment_date', $currentYear)
                ->exists();

            if (!$exists) {
                // 3. Generate the monthly rent record
                DB::table('rent_payments')->insert([
                    'lease_id'       => $lease->id,
                    'amount'         => $lease->rent_amount,
                    'payment_method' => 'Pending',
                    'payment_date'   => $today->toDateString(),
                    'status'         => 'unpaid',
                    'created_at'     => now()
                ]);

                // 4. Send notification to the renter (Optional but recommended)
                DB::table('notifications')->insert([
                    'user_id'    => $lease->renter_id,
                    'title'      => 'New Rent Invoice Generated',
                    'type'       => 'rent_due',
                    'is_read'    => 0,
                    'created_at' => now()
                ]);

                $count++;
                $this->info("Generated rent for Lease ID: {$lease->id}");
            }
        }

        $this->info("Successfully generated {$count} rent payments.");
        return 0;
    }
}
