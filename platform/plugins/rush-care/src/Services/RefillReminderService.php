<?php

namespace Botble\RushCare\Services;

use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\CreditBook;
use Botble\RushCare\Domain\Roles;
use Botble\RushCare\Models\RefillReminder;
use Botble\RushCare\Support\ShopContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Opt-in "time to reorder" messages after a web order. The customer picks when and ticks consent;
 * only the phone and the date are stored. The text names no medicine (health data stays off SMS).
 */
class RefillReminderService
{
    public const DAYS = [14, 30, 60, 90];

    public function __construct(private ShopContext $context, private MessagingProvider $messages) {}

    public function create(Order $order, string $phone, int $days): RefillReminder
    {
        $shopId = StorefrontStock::shopId() ?? throw new \LogicException('No storefront shop.');
        $remindOn = CarbonImmutable::parse(BusinessDate::of(CarbonImmutable::now('UTC')))->addDays($days)->toDateString();

        $keys = ['ec_order_id' => (int) $order->getKey(), 'remind_on' => $remindOn];

        return $this->context->within($shopId, Roles::OWNER, function () use ($keys, $phone): RefillReminder {
            try {
                return RefillReminder::query()->firstOrCreate($keys, ['phone' => CreditBook::phone($phone), 'consent_at' => now('UTC'), 'token' => Str::random(40)]);
            } catch (UniqueConstraintViolationException) {
                return RefillReminder::query()->where($keys)->firstOrFail(); // a double click stored it first
            }
        });
    }

    /** Console only: send every reminder due today or earlier, once. @return int sent */
    public function sendDue(): int
    {
        $this->context->system();
        $today = BusinessDate::of(CarbonImmutable::now('UTC'));
        $sent = 0;

        foreach (RefillReminder::query()->whereNull('sent_at')->whereNull('stopped_at')->where('remind_on', '<=', $today)->get() as $reminder) {
            try {
                $this->messages->send($reminder->phone, $this->text($reminder));
                // Consent was for this one message: the phone is not kept after it.
                $reminder->forceFill(['sent_at' => now('UTC'), 'phone' => ''])->save();
                $sent++;
            } catch (Throwable $e) {
                // Left unsent: tomorrow's run tries again.
                Log::warning('Rush Care: refill reminder not sent', ['reminder' => $reminder->id, 'error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    /** By the private token from the message; no shop context needed. */
    public function stop(string $token): bool
    {
        return RefillReminder::query()->withoutGlobalScope('shop')->where('token', $token)->whereNull('stopped_at')
            ->update(['stopped_at' => now('UTC'), 'phone' => '', 'updated_at' => now('UTC')]) > 0;
    }

    public function text(RefillReminder $reminder): string
    {
        return trans('plugins/rush-care::storefront.refill.message', [
            'shop' => function_exists('rc_store') ? rc_store('name') : 'Rush Care',
            'url' => route('public.products'),
            'stop' => route('rush-care.refill.stop', $reminder->token),
        ]);
    }
}
