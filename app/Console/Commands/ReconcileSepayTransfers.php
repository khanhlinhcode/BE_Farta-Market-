<?php

namespace App\Console\Commands;

use App\Models\PaymentTransaction;
use App\Services\SepayTransferIngest;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use UnexpectedValueException;

/** Pulls incoming transfers from SePay so a lost webhook does not lose a payment. */
class ReconcileSepayTransfers extends Command
{
    protected $signature = 'payments:reconcile
        {--from= : Start time, Vietnam time (default: 2 hours ago, or earlier after a failed run)}
        {--to= : End time, Vietnam time}
        {--apply : Store and apply transfers instead of only listing the missing ones}';

    protected $description = 'Reconcile SePay transfers with payment_transactions';

    private const LAST_SUCCESS = 'sepay:reconcile:last_success';

    public function handle(SepayTransferIngest $ingest): int
    {
        $token = (string) config('services.sepay.api_token');
        $account = trim((string) config('services.sepay.account_number'));
        if ($token === '' || $account === '') {
            $this->info('SePay API token or account number not set; nothing to do.');

            return self::SUCCESS;
        }

        $startedAt = now();
        $apply = $this->option('apply') || config('services.sepay.reconcile_apply');
        $count = 0;

        try {
            foreach ($this->rows($token) as $row) {
                // The API lists every account of the company; only the shop's receiving account matters.
                if (($row['transfer_type'] ?? null) !== 'in'
                    || trim((string) ($row['account_number'] ?? '')) !== $account
                    || (int) ($row['amount_in'] ?? 0) < 1
                    || ! is_string($row['id'] ?? null)) {
                    continue;
                }
                $transfer = $this->transfer($row, $account);

                if (! $apply) {
                    if (! $ingest->knows($transfer)) {
                        $count++;
                        $this->line("missing {$row['id']} amount={$transfer['amount']} reference={$transfer['reference_code']}");
                    }

                    continue;
                }

                // Already decided on an earlier run.
                if (PaymentTransaction::where('sepay_uuid', $row['id'])->where('outcome', '!=', 'received')->exists()) {
                    continue;
                }
                $ingest->ingest($transfer);
                $count++;
            }
        } catch (RequestException $exception) {
            $this->error("SePay API request failed with status {$exception->response->status()}.");

            return self::FAILURE;
        } catch (ConnectionException|UnexpectedValueException $exception) {
            $this->error('SePay API unreachable or returned an unexpected body.');

            return self::FAILURE;
        }

        // A manual window says nothing about the transfers outside it, so it never moves the cursor.
        if ($apply && ! $this->option('from') && ! $this->option('to')) {
            Cache::forever(self::LAST_SUCCESS, $startedAt->toIso8601String());
        }
        $this->info($apply ? "Processed {$count} transfers." : "{$count} transfers have no record.");

        return self::SUCCESS;
    }

    /** @return iterable<int, array<string, mixed>> */
    private function rows(string $token): iterable
    {
        $from = now()->subHours(2);
        if ($last = Cache::get(self::LAST_SUCCESS)) {
            $from = $from->min(Carbon::parse($last)->subMinutes(30));
        }
        $window = array_filter([
            'transaction_date_from' => $this->bankFormat($this->option('from') ?: $from),
            'transaction_date_to' => $this->option('to') ? $this->bankFormat($this->option('to')) : null,
        ]);

        $page = 1;
        do {
            $body = Http::withToken($token)->acceptJson()->timeout(20)
                ->retry(3, 1000, fn ($exception) => ! $exception instanceof RequestException
                    || $exception->response->status() !== 401)
                ->get(rtrim((string) config('services.sepay.api_base_url'), '/').'/transactions', $window + [
                    'transfer_type' => 'in', 'transaction_date_sort' => 'asc', 'per_page' => 100, 'page' => $page,
                ])->json();

            if (! is_array($body['data'] ?? null)) {
                throw new UnexpectedValueException('missing data');
            }
            yield from array_values($body['data']);

            $page++;
            // SePay allows 3 requests a second.
            Sleep::for(400)->milliseconds();
        } while ($body['meta']['pagination']['has_more'] ?? false);
    }

    private function bankFormat(string|Carbon $time): string
    {
        return ($time instanceof Carbon ? $time->copy() : Carbon::parse($time, PaymentTransaction::BANK_TIMEZONE))
            ->setTimezone(PaymentTransaction::BANK_TIMEZONE)->format('Y-m-d H:i:s');
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function transfer(array $row, string $account): array
    {
        $text = fn (string $key, int $max): ?string => mb_substr(trim((string) ($row[$key] ?? '')), 0, $max) ?: null;

        return [
            'provider_transaction_id' => null,
            'sepay_uuid' => $row['id'],
            'account_number' => $account,
            'amount' => (int) $row['amount_in'],
            'content' => $text('transaction_content', 1000),
            'code' => $text('code', 40),
            'reference_code' => $text('reference_number', 100),
            'bank_at' => PaymentTransaction::bankTime($row['transaction_date'] ?? null),
        ];
    }
}
