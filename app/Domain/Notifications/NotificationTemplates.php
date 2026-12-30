<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * Bilingual (English / Amharic) notification templates for Phase 2 commercial
 * events (spec §33). Each event carries a title and body per locale, with
 * `:placeholder` tokens filled at render time. English is the guaranteed
 * fallback; Amharic is provided for every event. Templates are data, so adding
 * an event or a locale is a content change, not a code change elsewhere.
 *
 * @phpstan-type Template array{title: string, body: string}
 */
final class NotificationTemplates
{
    /**
     * @return array<string, array<string, array{title: string, body: string}>>
     */
    public static function all(): array
    {
        return [
            'subscription.activated' => [
                'en' => ['title' => 'Subscription activated', 'body' => 'Your :plan subscription is now active. Thank you.'],
                'am' => ['title' => 'ምዝገባ ነቅቷል', 'body' => 'የ:plan ምዝገባዎ አሁን ንቁ ሆኗል። እናመሰግናለን።'],
            ],
            'trial.started' => [
                'en' => ['title' => 'Trial started', 'body' => 'Your free trial of :plan runs until :date.'],
                'am' => ['title' => 'የሙከራ ጊዜ ተጀምሯል', 'body' => 'የ:plan ነጻ የሙከራ ጊዜዎ እስከ :date ድረስ ይቆያል።'],
            ],
            'trial.ending' => [
                'en' => ['title' => 'Trial ending soon', 'body' => 'Your trial of :plan ends on :date. Add a payment method to keep your service.'],
                'am' => ['title' => 'የሙከራ ጊዜ ሊያልቅ ነው', 'body' => 'የ:plan የሙከራ ጊዜዎ :date ያልቃል። አገልግሎትዎን ለመቀጠል የክፍያ ዘዴ ያክሉ።'],
            ],
            'renewal.reminder' => [
                'en' => ['title' => 'Renewal reminder', 'body' => 'Your :plan subscription renews on :date for :amount.'],
                'am' => ['title' => 'የእድሳት ማስታወሻ', 'body' => 'የ:plan ምዝገባዎ :date ላይ በ:amount ይታደሳል።'],
            ],
            'renewal.invoice_created' => [
                'en' => ['title' => 'Renewal invoice ready', 'body' => 'Invoice :reference for :amount is ready to pay.'],
                'am' => ['title' => 'የእድሳት ደረሰኝ ተዘጋጅቷል', 'body' => 'ደረሰኝ :reference በ:amount ለክፍያ ተዘጋጅቷል።'],
            ],
            'payment.received' => [
                'en' => ['title' => 'Payment received', 'body' => 'We received your payment of :amount. Thank you.'],
                'am' => ['title' => 'ክፍያ ደርሷል', 'body' => 'የ:amount ክፍያዎ ደርሷል። እናመሰግናለን።'],
            ],
            'payment.failed' => [
                'en' => ['title' => 'Payment failed', 'body' => 'Your payment of :amount could not be completed. Please try again.'],
                'am' => ['title' => 'ክፍያ አልተሳካም', 'body' => 'የ:amount ክፍያዎ ሊጠናቀቅ አልቻለም። እባክዎ እንደገና ይሞክሩ።'],
            ],
            'receipt.issued' => [
                'en' => ['title' => 'Receipt issued', 'body' => 'Receipt :reference for :amount has been issued.'],
                'am' => ['title' => 'ደረሰኝ ተሰጥቷል', 'body' => 'ደረሰኝ :reference በ:amount ተሰጥቷል።'],
            ],
            'plan.upgraded' => [
                'en' => ['title' => 'Plan upgraded', 'body' => 'Your subscription was upgraded to :plan.'],
                'am' => ['title' => 'ዕቅድ ተሻሽሏል', 'body' => 'ምዝገባዎ ወደ :plan ተሻሽሏል።'],
            ],
            'plan.downgrade_scheduled' => [
                'en' => ['title' => 'Downgrade scheduled', 'body' => 'Your plan will change to :plan on :date.'],
                'am' => ['title' => 'ዝቅ ማድረግ ተይዟል', 'body' => 'ዕቅድዎ :date ላይ ወደ :plan ይቀየራል።'],
            ],
            'grace.entered' => [
                'en' => ['title' => 'Payment overdue', 'body' => 'Your subscription is in a grace period until :date. Please pay to avoid suspension.'],
                'am' => ['title' => 'ክፍያ አልፏል', 'body' => 'ምዝገባዎ እስከ :date ድረስ በማቆያ ጊዜ ላይ ነው። እገዳን ለማስቀረት እባክዎ ይክፈሉ።'],
            ],
            'subscription.suspended' => [
                'en' => ['title' => 'Subscription suspended', 'body' => 'Your subscription has been suspended for non-payment.'],
                'am' => ['title' => 'ምዝገባ ታግዷል', 'body' => 'ምዝገባዎ ባለመክፈል ምክንያት ታግዷል።'],
            ],
            'subscription.expired' => [
                'en' => ['title' => 'Subscription expired', 'body' => 'Your subscription has expired. Renew to restore access.'],
                'am' => ['title' => 'ምዝገባ አብቅቷል', 'body' => 'ምዝገባዎ አብቅቷል። መዳረሻን ለማስመለስ ያድሱ።'],
            ],
            'refund.completed' => [
                'en' => ['title' => 'Refund completed', 'body' => 'A refund of :amount has been completed.'],
                'am' => ['title' => 'ተመላሽ ተጠናቋል', 'body' => 'የ:amount ተመላሽ ገንዘብ ተጠናቋል።'],
            ],
            'addon.activated' => [
                'en' => ['title' => 'Add-on activated', 'body' => 'Your add-on :addon is now active.'],
                'am' => ['title' => 'ተጨማሪ ነቅቷል', 'body' => 'የ:addon ተጨማሪዎ አሁን ንቁ ነው።'],
            ],
            'addon.canceled' => [
                'en' => ['title' => 'Add-on canceled', 'body' => 'Your add-on :addon has been canceled.'],
                'am' => ['title' => 'ተጨማሪ ተሰርዟል', 'body' => 'የ:addon ተጨማሪዎ ተሰርዟል።'],
            ],
            'support.ticket.opened' => [
                'en' => ['title' => 'Support ticket opened', 'body' => 'Ticket :reference has been opened. We will respond shortly.'],
                'am' => ['title' => 'የድጋፍ ጥያቄ ተከፍቷል', 'body' => 'ጥያቄ :reference ተከፍቷል። በቅርቡ ምላሽ እንሰጣለን።'],
            ],
            'support.ticket.replied' => [
                'en' => ['title' => 'Support replied', 'body' => 'Support replied to ticket :reference.'],
                'am' => ['title' => 'ድጋፍ ምላሽ ሰጥቷል', 'body' => 'ድጋፍ ለጥያቄ :reference ምላሽ ሰጥቷል።'],
            ],
            'support.ticket.resolved' => [
                'en' => ['title' => 'Ticket resolved', 'body' => 'Ticket :reference has been resolved. Please rate our support.'],
                'am' => ['title' => 'ጥያቄ ተፈቷል', 'body' => 'ጥያቄ :reference ተፈቷል። እባክዎ ድጋፋችንን ይገምግሙ።'],
            ],
        ];
    }

    /** @return array<int, string> every known event key */
    public static function keys(): array
    {
        return array_keys(self::all());
    }
}
