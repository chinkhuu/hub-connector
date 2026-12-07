# Hub Connector

Laravel сайтыг нэгдсэн dashboard (hub)-тай холбодог package. Сайтад гарын үсгээр хамгаалагдсан цөөн endpoint нэмнэ. Hub эдгээрээр нэхэмжлэх, гүйлгээг татаж авна. Сайт зөвшөөрсөн бол hub тусдаа түлхүүрээр «төлбөр шалгах» зэрэг үйлдэл хийлгэж болно.

- Laravel 12 ба 13, PHP 8.2+
- Filament, Livewire-аас хамаарахгүй
- Сайтын төлбөрийн код, хүснэгтийг өөрчлөхгүй
- Тохируулаагүй үед бүх route 404 буцаана

## Суулгах

`composer.json`-д repository нэмнэ:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/chinkhuu/hub-connector.git" }
]
```

```bash
composer require chinkhuu/hub-connector
php artisan vendor:publish --tag=hub-config
php artisan hub:secret
```

`.env`:

```dotenv
HUB_KEY_ID=myplan
HUB_READ_SECRET=<hub:secret командын гаргасан утга>
HUB_ALLOWED_IPS=<hub серверийн IP, таслалаар олон байж болно>
```

`config/hub.php`-д adapter-аа заана:

```php
'adapter' => \App\Hub\SiteAdapter::class,
```

## Adapter бичих

Adapter нь сайтын аль өгөгдлийг hub руу гаргахыг тодорхойлно. Урсгал (stream) бүр нэг төрлийн мөр: төлөгдсөн invoice, зардал гэх мэт.

```php
namespace App\Hub;

use Chinkhuu\HubConnector\Contracts\HubAdapter;

class SiteAdapter implements HubAdapter
{
    public function streams(): array
    {
        return [new PaidInvoiceStream];
    }
}
```

```php
namespace App\Hub;

use App\Models\Invoice;
use Chinkhuu\HubConnector\Stream;
use Chinkhuu\HubConnector\Transaction;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class PaidInvoiceStream extends Stream
{
    public function name(): string
    {
        return 'invoices';
    }

    public function query(): EloquentBuilder|QueryBuilder
    {
        return Invoice::query()
            ->select(['id', 'amount', 'status', 'qpay_invoice_id', 'paid_at', 'created_at', 'updated_at'])
            ->where('status', 'paid');
    }

    public function occurredAt(): string|Expression
    {
        return 'paid_at';
    }

    public function map(object $row): Transaction
    {
        return new Transaction(
            product: 'financial-plan',
            provider: 'qpay',
            providerRef: $row->qpay_invoice_id,
            createdAt: $row->created_at,
        );
    }
}
```

Дүрмүүд:

- `query()` зөвхөн мөнгө бодитоор орсон мөрийг буцаана, эсвэл бүх мөрийг `paidWhen()`-тэй хамт (доорх «Төлөгдөөгүй мөр» хэсэг). Дуудах бүрд шинэ builder буцаана.
- QR зураг зэрэг том баганыг сонгохгүй: `select()`-д хэрэгтэй багануудаа нэрлэнэ.
- `occurredAt()` хэзээ ч `null` байж болохгүй. Хоосон байж болох бол `DB::raw('COALESCE(paid_at, updated_at)')` гэх мэтээр нөхнө.
- `attributes`-д утас, и-мэйл зэрэг хувийн мэдээлэл оруулахгүй. Холбоо барих хаягийг зөвхөн `customerEmail`, `customerPhone`-оор дамжуулна.
- Дүн нь бүхэл нэгжээр (төгрөг) байна. `amount()`-ийг дарж өөр багана зааж болно.
- Join хэрэглэвэл `keyColumn()`, `cursorColumn()`-ийг хүснэгтийн нэртэй нь (`invoices.id`) буцаана.

Мөрийн `id`, `amount`, `occurred_at`, `updated_at`-ийг connector өөрөө stream-ийн заасан багануудаас авдаг. Ингэснээр илгээсэн мөрүүд болон өдрийн нийлбэр нэг SQL-ээс гарч, хоорондоо зөрөх боломжгүй.

## Төлөгдөөгүй мөр ба хэрэглэгчийн мэдээлэл

Hub дээр хүлээгдэж буй нэхэмжлэхийг харах, хэрэглэгчийг и-мэйл эсвэл утсаар нь хайх бол stream бүх мөрийг төлөвтэй нь гаргана:

```php
public function query(): EloquentBuilder|QueryBuilder
{
    return Invoice::query()
        ->select(['invoices.id', 'invoices.report_id', 'invoices.amount', 'invoices.status', 'invoices.qpay_invoice_id', 'invoices.created_at'])
        ->with('report:id,email,phone');
}

// Төлөгдсөн бол төлсөн цаг, үгүй бол үүсгэсэн цаг.
public function occurredAt(): string|Expression
{
    return DB::raw("CASE WHEN invoices.status = 'paid' THEN COALESCE(invoices.paid_at, invoices.updated_at) ELSE invoices.created_at END");
}

// Өдрийн нийлбэрт төлөгдсөн хэсгийг тусад нь тоолох нөхцөл.
public function paidWhen(): ?Expression
{
    return DB::raw("invoices.status = 'paid'");
}

public function map(object $row): Transaction
{
    return new Transaction(
        status: $row->status === 'paid' ? 'paid' : 'pending',
        provider: 'qpay',
        providerRef: $row->qpay_invoice_id,
        createdAt: $row->created_at,
        customerEmail: $row->report?->email,
        customerPhone: $row->report?->phone,
    );
}
```

- Төлөв нь `paid`, `pending`, `failed`, `cancelled`, `expired`, `refunded`, `recorded`-ийн аль нэг. Hub орлогод зөвхөн `paid` (зардалд `recorded`) мөрийг тооцно.
- `paidWhen()` нь `map()`-ийн өгөх төлөвтэй таарах ёстой: зөрвөл hub-ийн шөнийн тулгалт тухайн өдрийг дахин уншина.
- Сайт төлөгдөөгүй мөрийг устгадаг бол (prune) hub тулгалтаараа тэдгээрийг өөр дээрээсээ хасна.

## Үйлдэл (action)

Үйлдэл нь hub-ийн хүсэлтээр сайтын нэг мөр дээр хийгдэх ажил, жишээ нь төлбөрийг төлбөрийн системээс шалгах. Сайтын өөрийн кодыг дахин ашиглаж, давтан дуудахад аюулгүй байхаар бичнэ:

```php
use Chinkhuu\HubConnector\Action;
use Chinkhuu\HubConnector\ActionResult;

class CheckPaymentAction extends Action
{
    public function name(): string
    {
        return 'check_payment';
    }

    public function stream(): string
    {
        return 'invoices';
    }

    public function handle(string $id): ActionResult
    {
        $invoice = Invoice::query()->find($id);

        if ($invoice === null) {
            return new ActionResult('not_found');
        }

        if ($invoice->isPaid()) {
            return new ActionResult('already_paid');
        }

        if (! app(QpayService::class)->isPaid($invoice)) {
            return new ActionResult('unpaid');
        }

        app(FulfillPaidInvoice::class)($invoice);

        return new ActionResult('paid', changed: true);
    }
}
```

Adapter нь `HasActions`-ийг хэрэгжүүлж үйлдлүүдээ жагсаана:

```php
class SiteAdapter implements HasActions, HubAdapter
{
    public function actions(): array
    {
        return [app(CheckPaymentAction::class)];
    }
}
```

Үйлдэл өгөгдөл өөрчилдөг тул **тусдаа secret**-ээр гарын үсэг зурагдана:

```bash
php artisan hub:secret --action
```

```dotenv
HUB_ACTION_SECRET=<дээрх командын гаргасан утга>
```

`HUB_ACTION_SECRET` тохируулаагүй, эсвэл `HUB_READ_SECRET`-тэй ижил бол үйлдлийн route 404 буцааж, manifest үйлдлийг жагсаахгүй. `config/hub.php`-г өмнө нь publish хийсэн сайт `secrets`-д `action` мөрийг гараар нэмнэ:

```php
'action' => array_values(array_filter([
    env('HUB_ACTION_SECRET'),
    env('HUB_ACTION_SECRET_PREVIOUS'),
])),
```

### Оролттой үйлдэл

Мөрийн түлхүүрээс гадна мэдээлэл хэрэгтэй үйлдэл (шинэ имэйл рүү дахин илгээх, гараар төлөгдсөн болгохын шалтгаан гэх мэт) `AcceptsInput`-ийг хэрэгжүүлнэ. Connector оролтыг үйлдэл ажиллахаас өмнө `rules()`-оор шалгаж, зөвхөн тэнд нэрлэсэн талбаруудыг `handle()`-д дамжуулна:

```php
use Chinkhuu\HubConnector\Action;
use Chinkhuu\HubConnector\ActionResult;
use Chinkhuu\HubConnector\Contracts\AcceptsInput;

class MarkPaidAction extends Action implements AcceptsInput
{
    public function name(): string
    {
        return 'mark_paid';
    }

    public function stream(): string
    {
        return 'invoices';
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }

    public function handle(string $id, array $input = []): ActionResult
    {
        // $input['reason'] шалгагдсан байна.
    }
}
```

Оролт буруу бол үйлдэл ажиллахгүй, `422 invalid_input` буцна. Оролт авдаггүй үйлдэлд илгээсэн `input`-ийг тоохгүй.

### Унтраалга ба өдрийн хязгаар

Аюултай үйлдлийг сайт өөрөө унтрааж, хязгаарлаж болно:

```php
public function enabled(): bool
{
    return (bool) config('hub.actions.mark_paid');
}

public function dailyLimit(): ?int
{
    return 20;
}
```

- `enabled()` нь `false` бол үйлдэл manifest-д гарахгүй, дуудахад `404 unknown_action` буцна. `hub:check` унтраалттай үйлдлүүдийг `switched off:` гэж харуулна.
- `dailyLimit()` нь 24 цагт үйлдлийн **өөрчилж болох мөрийн тоо**. Юу ч өөрчлөөгүй дуудлага тоологдохгүй. Хязгаарт хүрвэл `429 limit_reached` буцна. Hub эсвэл түүний secret буруу гарт орсон ч хохирлыг багасгана.

## Index

Дараалуулж унших хүсэлт хурдан байхын тулд stream-ийн шүүлтүүр, `updated_at`, `id` гурвыг хамарсан index хэрэгтэй. Төлөвөөр шүүдэггүй (бүх мөрийг гаргадаг) stream-д `['updated_at', 'id']` хангалттай:

```php
Schema::table('invoices', function (Blueprint $table) {
    $table->index(['status', 'updated_at', 'id'], 'invoices_hub_cursor_index');
});
```

Туршилтын өгөгдлөөр үүсгэсэн 290 мянган мөртэй (58 мянга нь төлөгдсөн) хүснэгт дээр MySQL 8.4-өөр хэмжихэд index-гүй бол хуудас бүр ~70 мс (бүтэн хүснэгт уншина), index-тэй бол 1 мс-ээс бага байсан.

## Шалгах

```bash
php artisan hub:check
```

Тохиргоо бүрэн эсэх, stream бүрийн нийт мөрийн тоо, дүнг харуулна. Hub дээрх тоотой тулгахад хэрэглэнэ.

## Endpoint-ууд

Бүгд гарын үсэг шаардана. Угтвар нь `/_hub/v1` (`HUB_PATH`-аар солигдоно). Унших (`GET`) хүсэлт `HUB_READ_SECRET`-ээр, үйлдэл (`POST`) `HUB_ACTION_SECRET`-ээр гарын үсэг зурагдана.

| Зам | Зориулалт |
| --- | --- |
| `/health` | Холболт шалгах |
| `/manifest` | Сайтын нэр, цагийн бүс, stream-үүд, асаалттай үйлдлүүд (авах оролт `input`, өдрийн хязгаар `daily_limit`-тэйгээ) |
| `/streams/{stream}?cursor=&limit=` | Cursor-оос хойш өөрчлөгдсөн мөрүүд, өөрчлөгдсөн дарааллаар |
| `/streams/{stream}?from=&to=&cursor=&limit=` | Заасан өдрүүдэд (сайтын цагаар) болсон бүх мөр |
| `/streams/{stream}/summary?from=&to=` | Өдөр тус бүрийн мөрийн тоо, нийлбэр (`count`, `amount`), төлөгдсөн хэсэг нь тусдаа (`paid_count`, `paid_amount`) |
| `POST /actions/{action}` | Body `{"id": "<мөрийн id>", "input": {...}}` (`input` нь оролттой үйлдэлд). Үйлдлийг ажиллуулж `outcome`, `changed`, `message` болон мөрийн шинэ төлөвийг (`row`) буцаана |

Мөрийн хэлбэр:

```json
{
    "id": "123",
    "kind": "revenue",
    "status": "paid",
    "amount": 9900,
    "currency": "MNT",
    "occurred_at": "2026-11-29T03:30:00Z",
    "created_at": "2026-11-29T03:00:00Z",
    "updated_at": "2026-11-29T03:30:05Z",
    "product": "financial-plan",
    "provider": "qpay",
    "provider_ref": "…",
    "customer": { "email": "bat@example.com", "phone": null },
    "attributes": {}
}
```

`customer` нь холбоо барих хаяггүй мөрд `null`. Цагууд UTC. Summary болон `from`/`to` нь сайтын цагийн бүсийн өдрөөр тооцогдоно; цагийн бүсийг manifest мэдээлнэ.

Сүүлийн `cursor_lag` секундэд (анхдагч 10) өөрчлөгдсөн мөрийг түр барина. Ингэснээр commit хийгдэж амжаагүй transaction-ы мөр cursor-ын ард үлдэж алдагдахгүй.

## Гарын үсэг

Хүсэлт бүр дөрвөн header-тэй:

| Header | Утга |
| --- | --- |
| `X-Hub-Key` | `HUB_KEY_ID` |
| `X-Hub-Timestamp` | Unix секунд |
| `X-Hub-Nonce` | 16–128 тэмдэгт (`A-Z a-z 0-9 _ -`), хүсэлт бүрд шинэ |
| `X-Hub-Signature` | Доорх мөрийн HMAC-SHA256, hex |

```
v1
{METHOD}
{/path}
{query: нэрээр эрэмбэлсэн, RFC 3986}
{timestamp}
{nonce}
{sha256(body)}
```

Hub тал `Chinkhuu\HubConnector\Signing\Signer`-ийг шууд ашиглана. Шалгалтын дараалал: IP, түлхүүр, цагийн зөрүү (±120 секунд), гарын үсэг, давтагдсан nonce.

## Аюулгүй байдал

- **Secret солих:** хуучин утгыг `HUB_READ_SECRET_PREVIOUS`-д шилжүүлж, шинийг `HUB_READ_SECRET`-д тавиад deploy хийнэ. Hub шинэ рүү шилжсэний дараа хуучныг устгана.
- **Үйлдлийн secret:** унших secret алдагдсан ч өгөгдөл өөрчлөх боломжгүй байхаар үйлдэл тусдаа secret-тэй. Солихдоо `HUB_ACTION_SECRET_PREVIOUS`-ийг мөн адил ашиглана. Үйлдлийн хүсэлт минутад 30-аар хязгаарлагдана (`action_rate_limit`).
- **IP жагсаалт:** `HUB_ALLOWED_IPS` хоосон бол ямар ч хаягаас дуудаж болно, зөвхөн гарын үсэг хамгаална. Manifest үүнийг `security.ip_restricted`-ээр мэдээлнэ.
- **Proxy:** сайт Cloudflare зэрэг proxy-ийн ард байвал Laravel-ийн trusted proxies зөв тохируулагдсан байх ёстой, эс бөгөөс IP шалгалт proxy-ийн хаягийг харна.
- **Secret-ийн урт:** 32 тэмдэгтээс богино secret-ийг тооцохгүй, connector идэвхгүй хэвээр үлдэнэ.
- **Олон домэйнтэй апп:** tenant бүр өөрийн домэйнтэй апп дээр `HUB_DOMAIN`-д төв домэйнээ тавина (жишээ нь `HUB_DOMAIN=watch.mn`). Тэгвэл connector-ийн route зөвхөн тэр домэйн дээр байх ба бусад бүх домэйн дээр энгийн 404 болно. Хоосон бол аппын хариулдаг бүх домэйн дээр ажиллана.

## Хөгжүүлэлт

```bash
composer install
composer test
composer lint
```

MySQL дээр ажиллуулах:

```bash
DB_CONNECTION=mysql DB_DATABASE=hub_connector_test DB_USERNAME=root DB_PASSWORD= composer test
```

`tests/Unit/SignerTest.php` дахь жишиг гарын үсэг нь протоколын тогтмол утга. Түүнийг өөрчилбөл суулгасан бүх сайттай холболт тасарна.
