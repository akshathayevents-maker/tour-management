<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\BookingChecklistItemController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingItemController;
use App\Http\Controllers\CompanySettingsController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactInsightsController;
use App\Http\Controllers\ContactInteractionController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\CustomerRefundController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnquiryBookingController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\FormLookupController;
use App\Http\Controllers\GstRegisterController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ItineraryBuilderController;
use App\Http\Controllers\ItineraryController;
use App\Http\Controllers\ItineraryDayController;
use App\Http\Controllers\ItineraryItemController;
use App\Http\Controllers\ItineraryTemplateController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\MoneyController;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\PaymentPlanController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\QuotationLineItemController;
use App\Http\Controllers\QuotationShareController;
use App\Http\Controllers\QuotationVersionController;
use App\Http\Controllers\ReferralCommissionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SupplierAvailabilityController;
use App\Http\Controllers\SupplierCalendarController;
use App\Http\Controllers\SupplierCalendarDayController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\SupplierSuggestionController;
use App\Http\Controllers\TravellerController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\TripCopyController;
use App\Http\Controllers\TripDocumentController;
use App\Http\Controllers\TripPageController;
use App\Http\Controllers\VoucherController;
use App\Services\OwnershipService;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// Customer's quotation. No login: the long random token is the key.
Route::get('q/{token}', [QuotationShareController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,shared-page')->name('quotations.public');

// Their answer. Counted apart from page views, which share one limit per address.
Route::middleware('throttle:10,1,quotation-answer')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::post('q/{token}/accept', [QuotationShareController::class, 'accept'])->name('quotations.public.accept');
    Route::post('q/{token}/change', [QuotationShareController::class, 'askForChange'])->name('quotations.public.change');
});

// Customer's page for a booked trip, on the same terms.
Route::get('t/{token}', [TripPageController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,shared-page')->name('trip-page.public');

// Customer's service vouchers, on the same terms.
Route::get('v/{token}', [VoucherController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,shared-page')->name('vouchers.public');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:10,1,login');
    Route::get('login/two-factor', [AuthenticatedSessionController::class, 'twoFactorForm'])->name('login.two-factor');
    Route::post('login/two-factor', [AuthenticatedSessionController::class, 'twoFactor'])->middleware('throttle:10,1,login-code');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:10,1,new-password')
        ->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Each person's own sign-in safety: password, two-step login, signed-in devices.
    Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
    Route::middleware('throttle:10,1,account')->group(function () {
        Route::put('account/password', [AccountController::class, 'password'])->name('account.password');
        Route::post('account/two-factor', [AccountController::class, 'startTwoFactor'])->name('account.two-factor.start');
        Route::post('account/two-factor/confirm', [AccountController::class, 'confirmTwoFactor'])->name('account.two-factor.confirm');
        Route::delete('account/two-factor', [AccountController::class, 'disableTwoFactor'])->name('account.two-factor.disable');
        Route::post('account/recovery-codes', [AccountController::class, 'recoveryCodes'])->name('account.recovery-codes');
        Route::delete('account/sessions', [AccountController::class, 'signOutOthers'])->name('account.sessions.destroy');
    });
    Route::get('activity', ActivityLogController::class)->name('activity.index');
    Route::get('money', MoneyController::class)->name('money');

    // Platform-level: super admin only (also hard-enforced by CompanyPolicy).
    Route::middleware('role:super_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('companies', CompanyController::class)->except(['show', 'destroy']);
        Route::patch('companies/{company}/toggle-active', [CompanyController::class, 'toggleActive'])
            ->name('companies.toggle-active');
    });

    // Staff management: super admin (all companies) + company admin (own company).
    Route::middleware('role:super_admin|company_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::patch('users/{user}/toggle-active', [UserController::class, 'toggleActive'])
            ->name('users.toggle-active');
        Route::post('users/{user}/send-link', [UserController::class, 'sendLink'])->name('users.send-link');
        Route::get('users/{user}/hand-over', [UserController::class, 'handOver'])->name('users.hand-over');
        Route::post('users/{user}/hand-over', [UserController::class, 'storeHandOver'])->name('users.hand-over.store');
    });

    // A company's own contact details and standard terms.
    Route::middleware('role:company_admin')->group(function () {
        Route::get('company-settings', [CompanySettingsController::class, 'edit'])->name('company-settings.edit');
        Route::put('company-settings', [CompanySettingsController::class, 'update'])->name('company-settings.update');
    });

    // Business data: company staff only. Super admin has no company and
    // has no reason to touch operational records.
    Route::middleware('role:company_admin|company_user')->group(function () {
        Route::get('search', SearchController::class)->name('search');

        // Before the resources, so "lookup" is never read as a record id.
        Route::get('customers/lookup', [FormLookupController::class, 'customers'])->name('customers.lookup');
        Route::get('trips/lookup', [FormLookupController::class, 'trips'])->name('trips.lookup');
        Route::get('hotels/lookup', [FormLookupController::class, 'hotels'])->name('hotels.lookup');
        Route::post('hotels/quick', [SupplierController::class, 'quickHotel'])->name('hotels.quick')->middleware('throttle:30,1');
        Route::get('duplicates', [FormLookupController::class, 'duplicates'])->name('duplicates.lookup');

        // Contacts: who sends the business work. Fixed addresses before the resource.
        Route::get('contacts/overview', [ContactInsightsController::class, 'overview'])->name('contacts.overview');
        Route::get('contacts/referrals', [ContactInsightsController::class, 'referrals'])->name('contacts.referrals');
        Route::get('contacts/lookup', [ContactController::class, 'lookup'])->name('contacts.lookup');
        Route::resource('contacts', ContactController::class)->except(['destroy']);
        Route::patch('contacts/{contact}/active', [ContactController::class, 'toggleActive'])->name('contacts.toggle-active');
        Route::post('customers/{customer}/contact', [ContactController::class, 'fromCustomer'])->name('contacts.from-customer');
        Route::post('suppliers/{supplier}/contact', [ContactController::class, 'fromSupplier'])->name('contacts.from-supplier');
        Route::post('contacts/{contact}/interactions', [ContactInteractionController::class, 'store'])->middleware('throttle:60,1')->name('contact-interactions.store');
        Route::delete('contact-interactions/{contactInteraction}', [ContactInteractionController::class, 'destroy'])->name('contact-interactions.destroy');
        Route::post('enquiries/{enquiry}/commission', [ReferralCommissionController::class, 'store'])->name('referral-commissions.store');
        Route::patch('referral-commissions/{referralCommission}', [ReferralCommissionController::class, 'update'])->name('referral-commissions.update');
        Route::delete('referral-commissions/{referralCommission}', [ReferralCommissionController::class, 'destroy'])->name('referral-commissions.destroy');

        Route::resource('customers', CustomerController::class)->except(['destroy']);
        Route::resource('leads', LeadController::class)->except(['destroy']);
        Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->name('leads.convert');
        Route::resource('enquiries', EnquiryController::class)->except(['destroy']);
        Route::patch('enquiries/{enquiry}/lost', [EnquiryController::class, 'markLost'])->name('enquiries.lost');
        Route::get('enquiries/{enquiry}/book', [EnquiryBookingController::class, 'create'])->name('enquiries.book');
        Route::post('enquiries/{enquiry}/book', [EnquiryBookingController::class, 'store'])->name('enquiries.book.store');

        Route::patch('owners/{type}/{key}', [OwnerController::class, 'update'])
            ->whereIn('type', array_keys(OwnershipService::TYPES))->name('owners.update');

        Route::resource('trips', TripController::class)->except(['destroy']);
        Route::get('trips/{trip}/copy', [TripCopyController::class, 'create'])->name('trips.copy.create');
        Route::post('trips/{trip}/copy', [TripCopyController::class, 'store'])->name('trips.copy.store');
        Route::post('trips/{trip}/travellers', [TravellerController::class, 'store'])->name('travellers.store');
        Route::post('trips/{trip}/travellers/copy', [TravellerController::class, 'copy'])->name('travellers.copy');
        Route::patch('travellers/{traveller}', [TravellerController::class, 'update'])->name('travellers.update');
        Route::delete('travellers/{traveller}', [TravellerController::class, 'destroy'])->name('travellers.destroy');
        Route::post('trips/{trip}/documents', [TripDocumentController::class, 'store'])->middleware('throttle:30,1')->name('trip-documents.store');
        Route::get('trip-documents/{tripDocument}', [TripDocumentController::class, 'show'])->name('trip-documents.show');
        Route::delete('trip-documents/{tripDocument}', [TripDocumentController::class, 'destroy'])->name('trip-documents.destroy');
        Route::post('trips/{trip}/itinerary', [ItineraryController::class, 'store'])->name('trips.itinerary.store');
        Route::get('trips/{trip}/itinerary/print', [ItineraryController::class, 'print'])->name('trips.itinerary.print');
        Route::patch('itineraries/{itinerary}', [ItineraryController::class, 'update'])->name('itineraries.update');

        Route::post('itineraries/{itinerary}/days', [ItineraryDayController::class, 'store'])->name('itinerary-days.store');
        Route::patch('itinerary-days/{itineraryDay}', [ItineraryDayController::class, 'update'])->name('itinerary-days.update');
        Route::delete('itinerary-days/{itineraryDay}', [ItineraryDayController::class, 'destroy'])->name('itinerary-days.destroy');

        Route::post('itinerary-days/{itineraryDay}/items', [ItineraryItemController::class, 'store'])->name('itinerary-items.store');
        Route::patch('itinerary-items/{itineraryItem}', [ItineraryItemController::class, 'update'])->name('itinerary-items.update');
        Route::delete('itinerary-items/{itineraryItem}', [ItineraryItemController::class, 'destroy'])->name('itinerary-items.destroy');
        Route::post('itinerary-items/{itineraryItem}/move', [ItineraryItemController::class, 'move'])->name('itinerary-items.move');

        Route::get('trips/{trip}/itinerary-builder', [ItineraryBuilderController::class, 'create'])->name('trips.itinerary-builder.create');
        Route::post('trips/{trip}/itinerary-builder', [ItineraryBuilderController::class, 'store'])->name('trips.itinerary-builder.store');

        Route::get('itinerary-templates', [ItineraryTemplateController::class, 'index'])->name('itinerary-templates.index');
        Route::get('itinerary-templates/create', [ItineraryTemplateController::class, 'create'])->name('itinerary-templates.create');
        Route::post('itinerary-templates', [ItineraryTemplateController::class, 'store'])->name('itinerary-templates.store');
        Route::get('itinerary-templates/{itineraryTemplate}', [ItineraryTemplateController::class, 'show'])->name('itinerary-templates.show');
        Route::get('itinerary-templates/{itineraryTemplate}/edit', [ItineraryTemplateController::class, 'edit'])->name('itinerary-templates.edit');
        Route::patch('itinerary-templates/{itineraryTemplate}', [ItineraryTemplateController::class, 'update'])->name('itinerary-templates.update');
        Route::patch('itinerary-templates/{itineraryTemplate}/toggle-active', [ItineraryTemplateController::class, 'toggleActive'])->name('itinerary-templates.toggle-active');
        Route::delete('itinerary-templates/{itineraryTemplate}', [ItineraryTemplateController::class, 'destroy'])->name('itinerary-templates.destroy');

        Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement'])->name('suppliers.statement');
        Route::resource('suppliers', SupplierController::class)->except(['destroy']);
        Route::post('suppliers/{supplier}/availabilities', [SupplierAvailabilityController::class, 'store'])->name('supplier-availabilities.store');
        Route::delete('supplier-availabilities/{supplierAvailability}', [SupplierAvailabilityController::class, 'destroy'])->name('supplier-availabilities.destroy');
        Route::get('calendar', SupplierCalendarController::class)->name('supplier-calendar');
        Route::get('calendar/{date}', SupplierCalendarDayController::class)
            ->where('date', '\d{4}-\d{2}-\d{2}')->name('supplier-calendar.day');
        Route::get('bookings/{booking}/supplier-suggestions', SupplierSuggestionController::class)->name('bookings.supplier-suggestions');

        Route::post('trips/{trip}/quotation', [QuotationController::class, 'store'])->name('trips.quotation.store');

        Route::get('quotation-versions/{quotationVersion}', [QuotationVersionController::class, 'show'])->name('quotation-versions.show');
        Route::get('quotation-versions/{quotationVersion}/print', [QuotationVersionController::class, 'print'])->name('quotation-versions.print');
        Route::patch('quotation-versions/{quotationVersion}', [QuotationVersionController::class, 'update'])->name('quotation-versions.update');
        Route::post('quotation-versions/{quotationVersion}/share', [QuotationShareController::class, 'store'])->name('quotation-versions.share');
        Route::delete('quotation-versions/{quotationVersion}/share', [QuotationShareController::class, 'destroy'])->name('quotation-versions.unshare');
        Route::post('quotation-versions/{quotationVersion}/send', [QuotationVersionController::class, 'send'])->name('quotation-versions.send');
        Route::post('quotation-versions/{quotationVersion}/accept', [QuotationVersionController::class, 'accept'])->name('quotation-versions.accept');
        Route::post('quotation-versions/{quotationVersion}/reject', [QuotationVersionController::class, 'reject'])->name('quotation-versions.reject');
        Route::post('quotation-versions/{quotationVersion}/new-version', [QuotationVersionController::class, 'newVersion'])->name('quotation-versions.new-version');

        Route::post('quotation-versions/{quotationVersion}/line-items', [QuotationLineItemController::class, 'store'])->name('quotation-line-items.store');
        Route::patch('quotation-line-items/{quotationLineItem}', [QuotationLineItemController::class, 'update'])->name('quotation-line-items.update');
        Route::delete('quotation-line-items/{quotationLineItem}', [QuotationLineItemController::class, 'destroy'])->name('quotation-line-items.destroy');

        Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('bookings/create', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('bookings', [BookingController::class, 'store'])->name('bookings.store');
        Route::post('quotation-versions/{quotationVersion}/booking', [BookingController::class, 'storeFromQuotation'])->name('quotation-versions.booking.store');
        Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::get('bookings/{booking}/print', [BookingController::class, 'print'])->name('bookings.print');
        Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
        Route::post('bookings/{booking}/complete', [BookingController::class, 'complete'])->name('bookings.complete');

        Route::post('bookings/{booking}/items', [BookingItemController::class, 'store'])->name('booking-items.store');
        Route::patch('booking-items/{bookingItem}', [BookingItemController::class, 'update'])->name('booking-items.update');
        Route::post('booking-items/{bookingItem}/ask-supplier', [BookingItemController::class, 'askSupplier'])->name('booking-items.ask-supplier');
        Route::patch('booking-items/{bookingItem}/quick', [BookingItemController::class, 'quickFill'])->name('booking-items.quick');
        Route::patch('booking-items/{bookingItem}/hotel', [BookingItemController::class, 'changeHotel'])->name('booking-items.hotel');
        Route::patch('booking-items/{bookingItem}/status', [BookingItemController::class, 'updateStatus'])->name('booking-items.status');

        Route::post('bookings/{booking}/checklist-items', [BookingChecklistItemController::class, 'store'])->name('booking-checklist-items.store');
        Route::patch('booking-checklist-items/{bookingChecklistItem}/complete', [BookingChecklistItemController::class, 'complete'])->name('booking-checklist-items.complete');
        Route::delete('booking-checklist-items/{bookingChecklistItem}', [BookingChecklistItemController::class, 'destroy'])->name('booking-checklist-items.destroy');

        Route::get('bookings/{booking}/vouchers', [VoucherController::class, 'print'])->name('vouchers.print');
        Route::get('bookings/{booking}/trip-page', [TripPageController::class, 'preview'])->name('trip-page.preview');
        Route::post('bookings/{booking}/trip-page/share', [TripPageController::class, 'store'])->name('trip-page.share');
        Route::delete('bookings/{booking}/trip-page/share', [TripPageController::class, 'destroy'])->name('trip-page.unshare');
        Route::post('bookings/{booking}/vouchers/share', [VoucherController::class, 'store'])->name('vouchers.share');
        Route::delete('bookings/{booking}/vouchers/share', [VoucherController::class, 'destroy'])->name('vouchers.unshare');

        Route::put('bookings/{booking}/payment-plan', [PaymentPlanController::class, 'update'])->name('payment-plan.update');
        Route::post('bookings/{booking}/payments', [CustomerPaymentController::class, 'store'])->name('customer-payments.store');
        Route::post('customer-payments/{customerPayment}/void', [CustomerPaymentController::class, 'void'])->name('customer-payments.void');
        Route::get('customer-payments/{customerPayment}/receipt', [CustomerPaymentController::class, 'receipt'])->name('customer-payments.receipt');
        Route::get('customer-payments/{customerPayment}/print', [CustomerPaymentController::class, 'print'])->name('customer-payments.print');
        Route::post('bookings/{booking}/refunds', [CustomerRefundController::class, 'store'])->name('customer-refunds.store');
        Route::post('customer-refunds/{customerRefund}/void', [CustomerRefundController::class, 'void'])->name('customer-refunds.void');
        Route::get('customer-refunds/{customerRefund}/print', [CustomerRefundController::class, 'print'])->name('customer-refunds.print');

        Route::post('bookings/{booking}/invoice', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::get('credit-notes/{creditNote}', [InvoiceController::class, 'creditNote'])->name('credit-notes.show');
        Route::get('money/sales-register', [GstRegisterController::class, 'index'])->name('gst-register.index');
        Route::get('money/sales-register.csv', [GstRegisterController::class, 'export'])->name('gst-register.export');
        Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
        Route::get('reports/monthly.csv', [ReportController::class, 'export'])->name('reports.monthly.export');

        Route::post('booking-items/{bookingItem}/supplier-payments', [SupplierPaymentController::class, 'store'])->name('supplier-payments.store');
        Route::post('supplier-payments/{supplierPayment}/void', [SupplierPaymentController::class, 'void'])->name('supplier-payments.void');

        Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
        Route::post('follow-ups', [FollowUpController::class, 'store'])->name('follow-ups.store');
        Route::patch('follow-ups/{followUp}/complete', [FollowUpController::class, 'complete'])->name('follow-ups.complete');
        Route::patch('follow-ups/{followUp}/reschedule', [FollowUpController::class, 'reschedule'])->name('follow-ups.reschedule');
        Route::patch('follow-ups/{followUp}/cancel', [FollowUpController::class, 'cancel'])->name('follow-ups.cancel');
    });
});
