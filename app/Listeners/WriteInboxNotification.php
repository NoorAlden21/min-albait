<?php

namespace App\Listeners;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Events\KitchenApproved;
use App\Events\KitchenRejected;
use App\Events\KitchenSubmitted;
use App\Events\OrderAccepted;
use App\Events\OrderCancelled;
use App\Events\OrderDelivered;
use App\Events\OrderPickedUp;
use App\Events\OrderPlaced;
use App\Events\OrderReadyForPickup;
use App\Events\OrderRejected;
use App\Events\ReportOpened;
use App\Events\WalletTopupConfirmed;
use App\Events\WalletTopupRejected;
use App\Events\WalletTopupRequested;
use App\Models\Kitchen;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTopup;
use App\Notifications\InboxNotifier;
use Illuminate\Events\Dispatcher;

class WriteInboxNotification
{
    public function __construct(private InboxNotifier $inbox) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(OrderPlaced::class, [self::class, 'orderPlaced']);
        $events->listen(OrderCancelled::class, [self::class, 'orderCancelled']);
        $events->listen(OrderAccepted::class, [self::class, 'orderAccepted']);
        $events->listen(OrderRejected::class, [self::class, 'orderRejected']);
        $events->listen(OrderReadyForPickup::class, [self::class, 'orderReadyForPickup']);
        $events->listen(OrderPickedUp::class, [self::class, 'orderPickedUp']);
        $events->listen(OrderDelivered::class, [self::class, 'orderDelivered']);
        $events->listen(ReportOpened::class, [self::class, 'reportOpened']);
        $events->listen(KitchenSubmitted::class, [self::class, 'kitchenSubmitted']);
        $events->listen(KitchenApproved::class, [self::class, 'kitchenApproved']);
        $events->listen(KitchenRejected::class, [self::class, 'kitchenRejected']);
        $events->listen(WalletTopupRequested::class, [self::class, 'topupRequested']);
        $events->listen(WalletTopupConfirmed::class, [self::class, 'topupConfirmed']);
        $events->listen(WalletTopupRejected::class, [self::class, 'topupRejected']);
    }

    public function orderPlaced(OrderPlaced $event): void
    {
        $cook = $this->cook($event->order);

        if ($cook === null) {
            return;
        }

        $this->inbox->send(
            $cook,
            NotificationType::OrderPlaced,
            'طلب جديد',
            'وصلك طلب جديد '.$event->order->order_number.'.',
            $this->orderData($event->order),
        );
    }

    public function orderCancelled(OrderCancelled $event): void
    {
        $cook = $this->cook($event->order);

        if ($cook === null) {
            return;
        }

        $this->inbox->send(
            $cook,
            NotificationType::OrderCancelled,
            'تم إلغاء الطلب',
            'ألغى الزبون الطلب '.$event->order->order_number.'.',
            $this->orderData($event->order),
        );
    }

    public function orderAccepted(OrderAccepted $event): void
    {
        $customer = $event->order->customer;

        if (! $customer instanceof User) {
            return;
        }

        $this->inbox->send(
            $customer,
            NotificationType::OrderAccepted,
            'تم قبول طلبك',
            'قبل المطبخ الطلب '.$event->order->order_number.'.',
            $this->orderData($event->order),
        );
    }

    public function orderRejected(OrderRejected $event): void
    {
        $customer = $event->order->customer;

        if (! $customer instanceof User) {
            return;
        }

        $this->inbox->send(
            $customer,
            NotificationType::OrderRejected,
            'تم رفض طلبك',
            'رفض المطبخ الطلب '.$event->order->order_number.'.',
            $this->orderData($event->order),
        );
    }

    public function orderReadyForPickup(OrderReadyForPickup $event): void
    {
        if ($event->order->status !== OrderStatus::ReadyForPickup) {
            return;
        }

        $customer = $event->order->customer;

        if (! $customer instanceof User) {
            return;
        }

        $this->inbox->send(
            $customer,
            NotificationType::OrderReadyForPickup,
            'طلبك جاهز',
            'الطلب '.$event->order->order_number.' جاهز للاستلام.',
            $this->orderData($event->order),
        );
    }

    public function orderPickedUp(OrderPickedUp $event): void
    {
        if ($event->order->status !== OrderStatus::PickedUp) {
            return;
        }

        $this->notifyOrderParties(
            $event->order,
            NotificationType::OrderPickedUp,
            'الطلب في الطريق',
            'الطلب '.$event->order->order_number.' خرج للتوصيل.',
        );
    }

    public function orderDelivered(OrderDelivered $event): void
    {
        if ($event->order->status !== OrderStatus::Delivered) {
            return;
        }

        $this->notifyOrderParties(
            $event->order,
            NotificationType::OrderDelivered,
            'تم توصيل الطلب',
            'تم توصيل الطلب '.$event->order->order_number.'.',
        );

        $customer = $event->order->customer;

        if ($customer instanceof User) {
            $this->inbox->send(
                $customer,
                NotificationType::ReviewRequested,
                'قيّم طلبك',
                'تم توصيل الطلب '.$event->order->order_number.'. شاركنا رأيك.',
                $this->orderData($event->order),
            );
        }
    }

    public function reportOpened(ReportOpened $event): void
    {
        $event->report->loadMissing('order');

        $this->inbox->sendToAdmins(
            NotificationType::ReportOpened,
            'بلاغ جديد',
            'وصلك بلاغ على الطلب '.$event->report->order?->order_number.'.',
            [
                'report_id' => $event->report->public_id,
                'order_id' => $event->report->order?->public_id ?? '',
            ],
        );
    }

    public function kitchenSubmitted(KitchenSubmitted $event): void
    {
        $this->inbox->sendToAdmins(
            NotificationType::KitchenSubmitted,
            'طلب مطبخ جديد',
            'مطبخ '.$event->kitchen->name_ar.' بانتظار المراجعة.',
            ['kitchen_id' => $event->kitchen->public_id],
        );
    }

    public function kitchenApproved(KitchenApproved $event): void
    {
        $owner = $event->kitchen->owner;

        if (! $owner instanceof User) {
            return;
        }

        $this->inbox->send(
            $owner,
            NotificationType::KitchenApproved,
            'تم اعتماد مطبخك',
            'يمكنك الآن فتح المطبخ واستقبال الطلبات.',
            ['kitchen_id' => $event->kitchen->public_id],
        );
    }

    public function kitchenRejected(KitchenRejected $event): void
    {
        $owner = $event->kitchen->owner;

        if (! $owner instanceof User) {
            return;
        }

        $this->inbox->send(
            $owner,
            NotificationType::KitchenRejected,
            'تم رفض طلب المطبخ',
            'عدّل بيانات المطبخ ثم أعد إرسال الطلب.',
            ['kitchen_id' => $event->kitchen->public_id],
        );
    }

    public function topupRequested(WalletTopupRequested $event): void
    {
        $event->topup->loadMissing('kitchen');

        $this->inbox->sendToAdmins(
            NotificationType::WalletTopupRequested,
            'طلب تعبئة جديد',
            'طلب تعبئة بانتظار المراجعة.',
            $this->topupData($event->topup),
        );
    }

    public function topupConfirmed(WalletTopupConfirmed $event): void
    {
        $cook = $this->cookForTopup($event->topup);

        if ($cook === null) {
            return;
        }

        $this->inbox->send(
            $cook,
            NotificationType::WalletTopupConfirmed,
            'تم تأكيد التعبئة',
            'أضيف '.$event->topup->amount.' ل.س إلى محفظة المطبخ.',
            $this->topupData($event->topup),
        );
    }

    public function topupRejected(WalletTopupRejected $event): void
    {
        $cook = $this->cookForTopup($event->topup);

        if ($cook === null) {
            return;
        }

        $reason = $event->topup->rejection_reason ?? 'تم رفض طلب التعبئة.';

        $this->inbox->send(
            $cook,
            NotificationType::WalletTopupRejected,
            'تم رفض التعبئة',
            $reason,
            $this->topupData($event->topup),
        );
    }

    private function notifyOrderParties(Order $order, NotificationType $type, string $title, string $body): void
    {
        $customer = $order->customer;

        if ($customer instanceof User) {
            $this->inbox->send($customer, $type, $title, $body, $this->orderData($order));
        }

        $cook = $this->cook($order);

        if ($cook !== null) {
            $this->inbox->send($cook, $type, $title, $body, $this->orderData($order));
        }
    }

    private function cook(Order $order): ?User
    {
        $order->loadMissing('kitchen.owner');
        $owner = $order->kitchen?->owner;

        return $owner instanceof User ? $owner : null;
    }

    private function cookForTopup(WalletTopup $topup): ?User
    {
        $topup->loadMissing('kitchen.owner');
        $owner = $topup->kitchen?->owner;

        return $owner instanceof User ? $owner : null;
    }

    /**
     * @return array{order_id: string}
     */
    private function orderData(Order $order): array
    {
        return ['order_id' => $order->public_id];
    }

    /**
     * @return array{topup_id: string, kitchen_id?: string}
     */
    private function topupData(WalletTopup $topup): array
    {
        $data = ['topup_id' => $topup->public_id];

        if ($topup->kitchen instanceof Kitchen) {
            $data['kitchen_id'] = $topup->kitchen->public_id;
        }

        return $data;
    }
}
