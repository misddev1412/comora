<?php

namespace App\Observers;

use App\Models\Order;
use App\Models\OrderActivity;
use App\Notifications\AdminNotification;
use App\Notifications\AdminNotifier;
use App\Notifications\OrderCreated;
use App\Notifications\OrderNeedsFulfillment;
use App\Notifications\OrderPaymentRecorded;
use App\Orders\OrderPayment;

/**
 * Order changes are recorded as OrderActivity rows (with the acting user)
 * by every order workflow, so notifications follow those records.
 */
class OrderActivityObserver
{
    public function created(OrderActivity $activity): void
    {
        $orderId = $activity->order_id;
        if ($orderId === null) {
            return;
        }

        $changes = is_array($activity->changes) ? $activity->changes : [];
        $actorId = $activity->actor_id;
        $actorName = $activity->actor_name;
        $event = $activity->event;
        $notifications = [];

        if (in_array($event, ['created', 'created_from_quote'], true)) {
            $notifications[] = fn (Order $order): AdminNotification => OrderCreated::fromOrder($order, $actorName, $event === 'created_from_quote');
        }

        $status = $changes['status'] ?? null;
        if (in_array($event, ['created', 'updated'], true) && is_array($status)
            && in_array($status['after'] ?? null, OrderNeedsFulfillment::STATUSES, true)
            && ! in_array($status['before'] ?? null, OrderNeedsFulfillment::STATUSES, true)) {
            $notifications[] = fn (Order $order): AdminNotification => OrderNeedsFulfillment::fromOrder($order, $status['after'], $actorName);
        }

        if (in_array($event, ['payment_recorded', 'refund_recorded'], true)) {
            $paid = $changes['paid_vnd'] ?? [];
            $difference = abs((OrderPayment::amount($paid['after'] ?? null) ?? 0) - (OrderPayment::amount($paid['before'] ?? null) ?? 0));
            $kind = $event === 'refund_recorded' ? OrderPaymentRecorded::REFUND : OrderPaymentRecorded::RECEIPT;
            $notifications[] = fn (Order $order): AdminNotification => OrderPaymentRecorded::fromOrder($order, $kind, OrderPayment::decimal($difference), $actorName);
        } elseif ($event === 'updated' && ($changes['payment_status']['after'] ?? null) === 'paid') {
            $notifications[] = fn (Order $order): AdminNotification => OrderPaymentRecorded::fromOrder($order, OrderPaymentRecorded::PAID, null, $actorName);
        }

        if ($notifications === []) {
            return;
        }

        AdminNotifier::afterCommit(function () use ($orderId, $actorId, $notifications): void {
            $order = Order::find($orderId);
            if ($order === null) {
                return;
            }

            foreach ($notifications as $make) {
                AdminNotifier::toPermissionHolders($make($order), $actorId);
            }
        });
    }
}
