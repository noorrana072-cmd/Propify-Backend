<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;



/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!

*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// AUTH APIS Route
use App\Http\Controllers\Auth\AuthController;
Route::post('/register',[AuthController::class,'new_register']);
Route::post('/verify_otp',[AuthController::class,'verify_otp']);
Route::post('/login',[AuthController::class,'user_login']);
Route::post('/logout',[AuthController::class,'user_logout']);
Route::post('/forgot_password',[AuthController::class,'forgot_password']);
Route::post('/update_roles',[AuthController::class,'update_roles']);
Route::post('/save_fcm_token',[AuthController::class,'save_fcm_token']);

// Manager APIs Routes
use App\Http\Controllers\Manager\ManagerDashboardController;

Route::get('/manager_dashboard', [ManagerDashboardController::class, 'dashboard']);
use App\Http\Controllers\Manager\ManagerPropertyController;

Route::get('/assigned_properties', [ManagerPropertyController::class, 'assignedProperties']);

Route::get('/manager_property_details', [ManagerPropertyController::class, 'accept_property_detail_show']);
use App\Http\Controllers\Manager\ManagerAssignmentController;

Route::post('/assignments_accept', [ManagerAssignmentController::class, 'acceptAssignment']);
Route::post('/assignments_decline', [ManagerAssignmentController::class, 'declineAssignment']);
use App\Http\Controllers\Manager\ManagerPropertyDetailController;

Route::get('/property_detail', [ManagerPropertyDetailController::class, 'propertyDetail']);

use App\Http\Controllers\Manager\ManagerOnboardController;

Route::get('/manager_onboard_renter', [ManagerOnboardController::class, 'fetchOnboardRenter']);

use App\Http\Controllers\Manager\ManagerLeaseController;

Route::post('/manager_activate_lease', [ManagerLeaseController::class, 'activateLease']);

use App\Http\Controllers\Manager\ManagerRentCollectionController;

Route::get('/manager/rent-collection', [ManagerRentCollectionController::class, 'getRentCollection']);

use App\Http\Controllers\Manager\ManagerMarkPaidController;

Route::post('/manager/mark-paid', [ManagerMarkPaidController::class, 'markPaid']);
use App\Http\Controllers\Manager\ManagerSendReminderController;

Route::post('/manager/send-reminder', [ManagerSendReminderController::class, 'sendReminder']);

use App\Http\Controllers\Manager\ManagerMaintenanceController;

Route::get('/manager/maintenance', [ManagerMaintenanceController::class, 'getList']);
Route::get('/manager/maintenance-detail', [ManagerMaintenanceController::class, 'getDetail']);
Route::post('/manager/maintenance-update-status', [ManagerMaintenanceController::class, 'updateStatus']);
Route::get('/manager/vendors',              [ManagerMaintenanceController::class, 'vendorsList']);
Route::post('/manager/assign-vendor',       [ManagerMaintenanceController::class, 'assignVendor']);

use App\Http\Controllers\Manager\ManagerChatController;

Route::post('/manager/chat/conversations', [ManagerChatController::class, 'getConversations']);

Route::post('/manager/chat/thread', [ManagerChatController::class, 'loadChatThread']);

Route::post('/manager/chat/send', [ManagerChatController::class, 'sendMessage']);

Route::post('/manager/chat/read', [ManagerChatController::class, 'autoReadMessages']);


use App\Http\Controllers\Vendor\VendorController;

Route::post('/manager/assign-vendor', [ManagerMaintenanceController::class, 'assignVendor']);
Route::get('/vendor/dashboard',    [VendorController::class, 'dashboard']);
Route::post('/vendor/accept-job',  [VendorController::class, 'acceptJob']);
Route::post('/vendor/decline-job', [VendorController::class, 'declineJob']);
Route::post('/vendor/update-job',  [VendorController::class, 'updateJob']);
Route::get('/vendor/job-history',  [VendorController::class, 'jobHistory']);
Route::post('/vendor/complete-job', [VendorController::class, 'completeJob']);

use App\Http\Controllers\Manager\ManagerFinancialReportController;

Route::get('/manager/financial-report', [ManagerFinancialReportController::class, 'manager_report']);

use App\Http\Controllers\Manager\ManagerPropertyRentReportController;
Route::get('/manager/property-rent-report', [ManagerPropertyRentReportController::class, 'getReport']);


// OWNER APIs Route
use App\Http\Controllers\Owner\OwnerPropertyController;
use App\Http\Controllers\Owner\OwnerPropertyListController;
use App\Http\Controllers\Owner\OwnerPropertyDetailController;
use App\Http\Controllers\Owner\ManagerController;
Route::post('/create_owner_property',[OwnerPropertyController::class,'createProperty']);
Route::post('/owner_properties',[OwnerPropertyListController::class,'ownerProperties']);
Route::post('/owner_property_detail',[OwnerPropertyDetailController::class,'owner_pro_Detail']);
Route::post('/update_property_status',[OwnerPropertyController::class,'unlistProperty']);
use App\Http\Controllers\Owner\OwnerManagerController;

Route::post('/assign_manager',[OwnerManagerController::class,'assignManager']);

Route::get('/managers',[ManagerController::class,'getManagers']);
Route::post('/self_manage_property',[OwnerManagerController::class,'selfManageProperty']);

use App\Http\Controllers\Owner\OwnerApplicationController;

Route::get('/owner_applications',[OwnerApplicationController::class,'getApplications']);

Route::post('/owner_applications_approve',[OwnerApplicationController::class,'approveApplication']);

Route::post('/owner_reject_application',[OwnerApplicationController::class,'rejectApplication']);

use App\Http\Controllers\Owner\FinancialReportController;

Route::get('/owner_financial_reports', [FinancialReportController::class, 'owner_report']);

// OWNER DASHBOARD WITH LIVE CHART
use App\Http\Controllers\Owner\OwnerDashboardController;
Route::get('/owner_dashboard', [OwnerDashboardController::class, 'dashboard']);
use App\Http\Controllers\Owner\ChatController;

Route::get('/owner_chat_list', [ChatController::class, 'getConversations']);
Route::get('/load_messages', [ChatController::class, 'loadChatThread']);
Route::post('/messages_send', [ChatController::class, 'sendMessage']);
Route::post('/messages_mark_read', [ChatController::class, 'autoReadMessages']);

// UPDATE PROPERTY 
Route::post('/update_property',[OwnerPropertyController::class,'updateProperty']);

// OWNER NOTIFICATIONS (Re-using Renter Notification logic since it's just user_id based)
use App\Http\Controllers\Renter\RenterNotificationController;
Route::get('/owner/notifications', [RenterNotificationController::class, 'renter_notification_index']);
Route::get('/owner/notifications/unread-count', [RenterNotificationController::class, 'renter_notification_index']);
Route::post('/owner/notifications/read', [RenterNotificationController::class, 'renter_markRead']);
Route::post('/owner/notifications/delete', [RenterNotificationController::class, 'renter_deleteNotification']);

// MANAGER NOTIFICATIONS
Route::get('/manager/notifications', [RenterNotificationController::class, 'renter_notification_index']);
Route::get('/manager/notifications/unread-count', [RenterNotificationController::class, 'renter_notification_index']);
Route::post('/manager/notifications/read', [RenterNotificationController::class, 'renter_markRead']);
Route::post('/manager/notifications/delete', [RenterNotificationController::class, 'renter_deleteNotification']);

// RENTER NOTIFICATIONS UNREAD-COUNT (for badge compatibility)
Route::get('/renter/notifications/unread-count', [RenterNotificationController::class, 'renter_notification_index']);

// VENDOR NOTIFICATIONS
Route::get('/vendor/notifications', [RenterNotificationController::class, 'renter_notification_index']);
Route::get('/vendor/notifications/unread-count', [RenterNotificationController::class, 'renter_notification_index']);
Route::post('/vendor/notifications/read', [RenterNotificationController::class, 'renter_markRead']);
Route::post('/vendor/notifications/delete', [RenterNotificationController::class, 'renter_deleteNotification']);

use App\Http\Controllers\Api\OwnerSelfManageController;
Route::post('set_self_manage',            [OwnerSelfManageController::class, 'setSelfManage']);
Route::post('owner_property_dashboard',   [OwnerSelfManageController::class, 'propertyDashboard']);
Route::post('owner_collect_rent',         [OwnerSelfManageController::class, 'collectRent']);
Route::post('owner_rent_history',         [OwnerSelfManageController::class, 'rentHistory']);
Route::post('owner_send_rent_reminder',   [OwnerSelfManageController::class, 'sendRentReminder']);
Route::post('owner_onboard_renter',       [OwnerSelfManageController::class, 'onboardRenter']);
Route::post('owner_end_tenancy',          [OwnerSelfManageController::class, 'endTenancy']);
Route::post('owner_maintenance_list',     [OwnerSelfManageController::class, 'maintenanceList']);
Route::post('owner_update_maintenance',   [OwnerSelfManageController::class, 'updateMaintenanceStatus']);
Route::post('owner_assign_vendor',        [OwnerSelfManageController::class, 'assignVendor']);
Route::post('owner_available_vendors',    [OwnerSelfManageController::class, 'availableVendors']);

// RENTER APIs Route
use App\Http\Controllers\Renter\RenterPropertyController;
use App\Http\Controllers\Renter\RenterPropertyDetailController;

Route::get('/renter_properties',[RenterPropertyController::class,'browseProperties']);
Route::post('/renter_property_detail',[RenterPropertyDetailController::class,'propertyDetail']);
use App\Http\Controllers\Renter\RenterApplicationController;

Route::post('/apply_property',[RenterApplicationController::class,'applyProperty']);

Route::get('/my_applications',[RenterApplicationController::class,'myApplications']); 

use App\Http\Controllers\Renter\RenterDashboardController;

Route::get('/renter_dashboard',[RenterDashboardController::class,'dashboard']); 

use App\Http\Controllers\Renter\RenterPaymentController;

Route::get('/renter_payments',[RenterPaymentController::class,'getPayments']);
Route::post('/renter_pay_rent',[RenterPaymentController::class,'payRent']);

use App\Http\Controllers\Renter\StripePaymentController;
Route::post('/renter_create_payment_intent', [StripePaymentController::class, 'createPaymentIntent']);
Route::post('/renter_confirm_stripe_payment', [StripePaymentController::class, 'confirmPayment']);

use App\Http\Controllers\Renter\MaintenanceCategoryController;

Route::get('/renter_maintenance_categories', [MaintenanceCategoryController::class, 'getMaintenanceCategories']);

use App\Http\Controllers\Renter\MaintenanceRequestController;

Route::post('/renter_submit_issue', [MaintenanceRequestController::class, 'submitIssue']);

use App\Http\Controllers\Renter\RenterMessageController;

Route::get('/renter_chat_list', [RenterMessageController::class, 'chatList']);

Route::get('/renter_chat_thread', [RenterMessageController::class, 'renter_chatThread']);

Route::post('/renter_send_message', [RenterMessageController::class, 'renter_sendMessage']);

Route::post('/renter_mark_read', [RenterMessageController::class, 'renter_markAsRead']);

Route::get('/renter/notifications', [RenterNotificationController::class, 'renter_notification_index']);

Route::post('/renter_notifications_read', [RenterNotificationController::class, 'renter_markRead']);
// get all Amenity
use App\Http\Controllers\Owner\AmenityController;

Route::get('/amenities',[AmenityController::class,'getAmenities']);

// Renter Bidding
Route::post('/renter/apply-with-bid', [\App\Http\Controllers\Renter\RenterApplicationController::class, 'applyProperty']);
Route::post('/renter/respond-counter', [\App\Http\Controllers\Renter\RenterApplicationController::class, 'respondCounter']);

// Owner Bidding
Route::post('/owner/decide-bid', [App\Http\Controllers\Owner\OwnerApplicationController::class, 'decideBid']);
Route::post('/owner/counter-offer', [App\Http\Controllers\Owner\OwnerApplicationController::class, 'counterOffer']);
