# Hub Connector

Laravel сайтыг нэгдсэн dashboard (hub)-тай холбодог package. Сайтад гарын үсгээр хамгаалагдсан, зөвхөн уншдаг цөөн endpoint нэмнэ. Hub эдгээрээр төлөгдсөн гүйлгээг татаж авна.

- Laravel 12 ба 13, PHP 8.2+
- Filament, Livewire-аас хамаарахгүй
- Сайтын төлбөрийн код, хүснэгтийг өөрчлөхгүй
- Тохируулаагүй үед бүх route 404 буцаана

## Суулгах

`composer.json`-д repository нэмнэ:

```json
"repositories": [
    { "type": "vcs", "url": "git@github.com:chinkhuu/hub-connector.git" }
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

- `query()` зөвхөн мөнгө бодитоор орсон мөрийг буцаана. Дуудах бүрд шинэ builder буцаана.
- QR зураг зэрэг том баганыг сонгохгүй: `select()`-д хэрэгтэй багануудаа нэрлэнэ.
- `occurredAt()` хэзээ ч `null` байж болохгүй. Хоосон байж болох бол `DB::raw('COALESCE(paid_at, updated_at)')` гэх мэтээр нөхнө.
- `map()` болон `attributes`-д утас, и-мэйл зэрэг хувийн мэдээлэл оруулахгүй.
- Дүн нь бүхэл нэгжээр (төгрөг) байна. `amount()`-ийг дарж өөр багана зааж болно.
- Join хэрэглэвэл `keyColumn()`, `cursorColumn()`-ийг хүснэгтийн нэртэй нь (`invoices.id`) буцаана.

Мөрийн `id`, `amount`, `occurred_at`, `updated_at`-ийг connector өөрөө stream-ийн заасан багануудаас авдаг. Ингэснээр илгээсэн мөрүүд болон өдрийн нийлбэр нэг SQL-ээс гарч, хоорондоо зөрөх боломжгүй.

## Index

Дараалуулж унших хүсэлт хурдан байхын тулд stream-ийн шүүлтүүр, `updated_at`, `id` гурвыг хамарсан index хэрэгтэй:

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

Бүгд `GET`, бүгд гарын үсэг шаардана. Угтвар нь `/_hub/v1` (`HUB_PATH`-аар солигдоно).

| Зам | Зориулалт |
| --- | --- |
| `/health` | Холболт шалгах |
| `/manifest` | Сайтын нэр, цагийн бүс, stream-үүдийн жагсаалт |
| `/streams/{stream}?cursor=&limit=` | Cursor-оос хойш өөрчлөгдсөн мөрүүд, өөрчлөгдсөн дарааллаар |
| `/streams/{stream}?from=&to=&cursor=&limit=` | Заасан өдрүүдэд (сайтын цагаар) болсон бүх мөр |
| `/streams/{stream}/summary?from=&to=` | Өдөр тус бүрийн мөрийн тоо, нийлбэр |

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
    "attributes": {}
}
```

Цагууд UTC. Summary болон `from`/`to` нь сайтын цагийн бүсийн өдрөөр тооцогдоно; цагийн бүсийг manifest мэдээлнэ.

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
- **IP жагсаалт:** `HUB_ALLOWED_IPS` хоосон бол ямар ч хаягаас дуудаж болно, зөвхөн гарын үсэг хамгаална. Manifest үүнийг `security.ip_restricted`-ээр мэдээлнэ.
- **Proxy:** сайт Cloudflare зэрэг proxy-ийн ард байвал Laravel-ийн trusted proxies зөв тохируулагдсан байх ёстой, эс бөгөөс IP шалгалт proxy-ийн хаягийг харна.
- **Secret-ийн урт:** 32 тэмдэгтээс богино secret-ийг тооцохгүй, connector идэвхгүй хэвээр үлдэнэ.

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
