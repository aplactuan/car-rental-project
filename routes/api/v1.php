<?php

use App\Http\Controllers\V1\Audits\ListAuditsController;
use App\Http\Controllers\V1\Availability\ListAvailabilityController;
use App\Http\Controllers\V1\Backups\CreateBackupController;
use App\Http\Controllers\V1\Backups\DownloadBackupController;
use App\Http\Controllers\V1\Backups\ListBackupsController;
use App\Http\Controllers\V1\Backups\RestoreBackupController;
use App\Http\Controllers\V1\Billing\BillingSummaryController;
use App\Http\Controllers\V1\BillPayments\AddBillPaymentController;
use App\Http\Controllers\V1\BillPayments\DeleteBillPaymentController;
use App\Http\Controllers\V1\BillPayments\ListBillPaymentsController;
use App\Http\Controllers\V1\Bills\AddBillController;
use App\Http\Controllers\V1\Bills\DeleteBillController;
use App\Http\Controllers\V1\Bills\InvoiceController;
use App\Http\Controllers\V1\Bills\ListBillsController;
use App\Http\Controllers\V1\Bills\ShowBillController;
use App\Http\Controllers\V1\Bills\UpdateBillController;
use App\Http\Controllers\V1\Bookings\ListAllBookingsController;
use App\Http\Controllers\V1\Cars\AddCarController;
use App\Http\Controllers\V1\Cars\ImportCarsController;
use App\Http\Controllers\V1\Cars\ListAvailableCarsController;
use App\Http\Controllers\V1\Cars\ShowCarImportController;
use App\Http\Controllers\V1\Cars\SingleCarController;
use App\Http\Controllers\V1\Cars\UpdateCarController;
use App\Http\Controllers\V1\Customers\AddCustomerController;
use App\Http\Controllers\V1\Customers\AddCustomerTransactionController;
use App\Http\Controllers\V1\Customers\DeleteCustomerController;
use App\Http\Controllers\V1\Customers\DeleteCustomerTransactionController;
use App\Http\Controllers\V1\Customers\GetCustomerChildrenController;
use App\Http\Controllers\V1\Customers\GetCustomerParentController;
use App\Http\Controllers\V1\Customers\ListCustomerBillsController;
use App\Http\Controllers\V1\Customers\ListCustomerProgramsController;
use App\Http\Controllers\V1\Customers\ListCustomersController;
use App\Http\Controllers\V1\Customers\ListCustomerTransactionsController;
use App\Http\Controllers\V1\Customers\SingleCustomerController;
use App\Http\Controllers\V1\Customers\SingleCustomerTransactionController;
use App\Http\Controllers\V1\Customers\UpdateCustomerController;
use App\Http\Controllers\V1\Customers\UpdateCustomerTransactionController;
use App\Http\Controllers\V1\Dashboard\CustomerOverviewController;
use App\Http\Controllers\V1\Dashboard\MonthReportController;
use App\Http\Controllers\V1\Dashboard\ProgramRankingsController;
use App\Http\Controllers\V1\Dashboard\RecentBillsController;
use App\Http\Controllers\V1\Dashboard\RecentInvoicesController;
use App\Http\Controllers\V1\Dashboard\RecentTripReportsController;
use App\Http\Controllers\V1\Dashboard\SearchTripReportsController;
use App\Http\Controllers\V1\Drivers\AddDriverController;
use App\Http\Controllers\V1\Drivers\ImportDriversController;
use App\Http\Controllers\V1\Drivers\ListDriverNamesController;
use App\Http\Controllers\V1\Drivers\ListDriversController;
use App\Http\Controllers\V1\Drivers\ShowDriverImportController;
use App\Http\Controllers\V1\Drivers\SingleDriverController;
use App\Http\Controllers\V1\Drivers\UpdateDriverController;
use App\Http\Controllers\V1\Invoices\AddInvoiceController;
use App\Http\Controllers\V1\Invoices\AttachTripReportsToInvoiceController;
use App\Http\Controllers\V1\Invoices\DeleteInvoiceController;
use App\Http\Controllers\V1\Invoices\DetachTripReportsFromInvoiceController;
use App\Http\Controllers\V1\Invoices\ListInvoicesController;
use App\Http\Controllers\V1\Invoices\ShowInvoiceController;
use App\Http\Controllers\V1\Invoices\UpdateInvoiceController;
use App\Http\Controllers\V1\Programs\AddProgramController;
use App\Http\Controllers\V1\Programs\DeleteProgramController;
use App\Http\Controllers\V1\Programs\ListProgramsController;
use App\Http\Controllers\V1\Programs\SingleProgramController;
use App\Http\Controllers\V1\Programs\UpdateProgramController;
use App\Http\Controllers\V1\PurchaseOrders\AddPurchaseOrderController;
use App\Http\Controllers\V1\PurchaseOrders\DeletePurchaseOrderController;
use App\Http\Controllers\V1\PurchaseOrders\ListPurchaseOrdersController;
use App\Http\Controllers\V1\PurchaseOrders\SinglePurchaseOrderController;
use App\Http\Controllers\V1\PurchaseOrders\UpdatePurchaseOrderController;
use App\Http\Controllers\V1\Transactions\AddBookingController;
use App\Http\Controllers\V1\Transactions\AddTransactionController;
use App\Http\Controllers\V1\Transactions\DeleteBookingController;
use App\Http\Controllers\V1\Transactions\ListBookingsController;
use App\Http\Controllers\V1\Transactions\ListTransactionsController;
use App\Http\Controllers\V1\Transactions\SingleBookingController;
use App\Http\Controllers\V1\Transactions\SingleTransactionController;
use App\Http\Controllers\V1\Transactions\UpdateBookingController;
use App\Http\Controllers\V1\TripReports\AddTripReportController;
use App\Http\Controllers\V1\TripReports\DeleteTripReportController;
use App\Http\Controllers\V1\TripReports\ListTripReportsController;
use App\Http\Controllers\V1\TripReports\ShowTripReportController;
use App\Http\Controllers\V1\TripReports\UpdateTripReportController;
use App\Http\Controllers\V1\Users\AddUserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('/audits', ListAuditsController::class);

    Route::get('/backups', ListBackupsController::class);
    Route::post('/backups', CreateBackupController::class);
    Route::get('/backups/{filename}', DownloadBackupController::class)
        ->where('filename', 'car-rental-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz');
    Route::post('/backups/{filename}/restore', RestoreBackupController::class)
        ->where('filename', 'car-rental-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz');

    Route::prefix('dashboard')->group(function () {
        Route::get('/customer-overview', CustomerOverviewController::class);
        Route::get('/program-rankings', ProgramRankingsController::class);
        Route::get('/trip-reports/recent', RecentTripReportsController::class);
        Route::get('/trip-reports/search', SearchTripReportsController::class);
        Route::get('/invoices/recent', RecentInvoicesController::class);
        Route::get('/billing/recent', RecentBillsController::class);
        Route::get('/month-report', MonthReportController::class);
    });

    Route::post('/cars', AddCarController::class);
    Route::post('/cars/import', ImportCarsController::class);
    Route::get('/cars/imports/{carImport}', ShowCarImportController::class);
    Route::get('/cars', ListAvailableCarsController::class);
    Route::get('/cars/{car}', SingleCarController::class);
    Route::put('/cars/{car}', UpdateCarController::class);

    Route::post('/drivers', AddDriverController::class);
    Route::post('/drivers/import', ImportDriversController::class);
    Route::get('/drivers/imports/{driverImport}', ShowDriverImportController::class);
    Route::get('/drivers/names', ListDriverNamesController::class);
    Route::get('/drivers', ListDriversController::class);
    Route::get('/drivers/{driver}', SingleDriverController::class);
    Route::put('/drivers/{driver}', UpdateDriverController::class);

    Route::post('/customers', AddCustomerController::class);
    Route::get('/customers', ListCustomersController::class);
    Route::get('/customers/{customer}/children', GetCustomerChildrenController::class);
    Route::get('/customers/{customer}/parent', GetCustomerParentController::class);
    Route::get('/customers/{customer}/programs', ListCustomerProgramsController::class);
    Route::get('/customers/{customer}', SingleCustomerController::class);
    Route::put('/customers/{customer}', UpdateCustomerController::class);
    Route::delete('/customers/{customer}', DeleteCustomerController::class);

    Route::post('/programs', AddProgramController::class);
    Route::get('/programs', ListProgramsController::class);
    Route::get('/programs/{program}', SingleProgramController::class);
    Route::put('/programs/{program}', UpdateProgramController::class);
    Route::delete('/programs/{program}', DeleteProgramController::class);

    Route::post('/purchase-orders', AddPurchaseOrderController::class);
    Route::get('/purchase-orders', ListPurchaseOrdersController::class);
    Route::get('/purchase-orders/{purchaseOrder}', SinglePurchaseOrderController::class);
    Route::put('/purchase-orders/{purchaseOrder}', UpdatePurchaseOrderController::class);
    Route::delete('/purchase-orders/{purchaseOrder}', DeletePurchaseOrderController::class);
    Route::post('/purchase-orders/{purchaseOrder}/trip-reports', AddTripReportController::class);
    Route::get('/purchase-orders/{purchaseOrder}/trip-reports', ListTripReportsController::class);
    Route::get('/purchase-orders/{purchaseOrder}/trip-reports/{tripReport}', ShowTripReportController::class);
    Route::put('/purchase-orders/{purchaseOrder}/trip-reports/{tripReport}', UpdateTripReportController::class);
    Route::delete('/purchase-orders/{purchaseOrder}/trip-reports/{tripReport}', DeleteTripReportController::class);
    Route::post('/purchase-orders/{purchaseOrder}/invoices', AddInvoiceController::class);
    Route::get('/purchase-orders/{purchaseOrder}/invoices', ListInvoicesController::class);
    Route::get('/purchase-orders/{purchaseOrder}/invoices/{invoice}', ShowInvoiceController::class);
    Route::put('/purchase-orders/{purchaseOrder}/invoices/{invoice}', UpdateInvoiceController::class);
    Route::delete('/purchase-orders/{purchaseOrder}/invoices/{invoice}', DeleteInvoiceController::class);
    Route::post('/purchase-orders/{purchaseOrder}/invoices/{invoice}/trip-reports', AttachTripReportsToInvoiceController::class);
    Route::delete('/purchase-orders/{purchaseOrder}/invoices/{invoice}/trip-reports', DetachTripReportsFromInvoiceController::class);

    Route::get('/billing/summary', BillingSummaryController::class);
    Route::get('/bills', ListBillsController::class);

    Route::post('/customers/{customer}/transactions', AddCustomerTransactionController::class);
    Route::get('/customers/{customer}/bills', ListCustomerBillsController::class);
    Route::get('/customers/{customer}/transactions', ListCustomerTransactionsController::class);
    Route::get('/customers/{customer}/transactions/{transaction}', SingleCustomerTransactionController::class);
    Route::put('/customers/{customer}/transactions/{transaction}', UpdateCustomerTransactionController::class);
    Route::delete('/customers/{customer}/transactions/{transaction}', DeleteCustomerTransactionController::class);

    Route::post('/transactions', AddTransactionController::class);
    Route::get('/transactions', ListTransactionsController::class);
    Route::get('/transactions/{transaction}', SingleTransactionController::class);
    Route::post('/transactions/{transaction}/bill', AddBillController::class);
    Route::get('/transactions/{transaction}/bill', ShowBillController::class);
    Route::get('/transactions/{transaction}/bill/invoice', InvoiceController::class);
    Route::patch('/transactions/{transaction}/bill', UpdateBillController::class);
    Route::delete('/transactions/{transaction}/bill', DeleteBillController::class);
    Route::post('/transactions/{transaction}/bill/payments', AddBillPaymentController::class);
    Route::get('/transactions/{transaction}/bill/payments', ListBillPaymentsController::class);
    Route::delete('/transactions/{transaction}/bill/payments/{payment}', DeleteBillPaymentController::class);

    Route::post('/transactions/{transaction}/book', AddBookingController::class);
    Route::get('/transactions/{transaction}/bookings', ListBookingsController::class);
    Route::get('/transactions/{transaction}/bookings/{booking}', SingleBookingController::class);
    Route::put('/transactions/{transaction}/bookings/{booking}', UpdateBookingController::class);
    Route::delete('/transactions/{transaction}/bookings/{booking}', DeleteBookingController::class);

    Route::get('/availability', ListAvailabilityController::class);

    Route::get('/bookings', ListAllBookingsController::class);
});

Route::prefix('v1')->group(function () {
    Route::post('/users', AddUserController::class)->middleware('user-registration-enabled');
});
