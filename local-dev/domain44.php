<?php
declare(strict_types=1);

use App\Domain\Lis\{StockAllocation,Registry,BookingDirectory,ReceivedSamples};
use Illuminate\Support\Carbon;

require __DIR__.'/../backend/vendor/autoload.php';

function expect44(bool $ok, string $case): void
{
    if (!$ok) throw new RuntimeException($case);
}

foreach (['٠٧٧٠٠٠٠٠١٢٣','۰۰۹۶۴۷۷۰۰۰۰۰۱۲۳','+964 770-0000123'] as $phone) {
    expect44(Registry::phone($phone)==='07700000123','Iraqi phone');
}
$lots=[];
foreach (['past'=>'2026-12-27','open'=>null,'soon'=>'2026-12-28','next'=>'2027-01-01'] as $id=>$date) {
    $lots[$id]=['item'=>'item','expiry'=>$date,'remaining'=>3];
}
$plan=StockAllocation::plan($lots,['item'=>7],'2026-12-28');
expect44(array_column($plan,'lot')===['soon','next','open'] && array_column($plan,'qty')===[3,3,1],'expiry and split');
expect44(StockAllocation::plan($lots,['item'=>1,'other'=>1],'2026-12-28')===null,'atomic shortage');
expect44(StockAllocation::plan($lots,['item'=>10],'2026-12-28')===null,'expired stock excluded');
$rows=collect([(object)['scope'=>'{"assays":["CBC"]}','code'=>'S1'],(object)['scope'=>'{"assays":["TSH"]}','code'=>'S2']]);
expect44(ReceivedSamples::matching($rows,'CBC')->all()===['S1'],'assay scope');
$now=Carbon::parse('2026-12-31 23:59:00','Asia/Baghdad');
Carbon::setTestNow($now);
$slot=$now->copy()->addMinute();
$lab=(object)['ends'=>'2027-01-02 00:00:00+03','quota'=>1,'used'=>0];
expect44(BookingDirectory::available($lab,$slot),'future booking');
$lab->used=1;
expect44(!BookingDirectory::available($lab,$slot),'quota exhausted');
$b=(object)['state'=>'confirmed','starts'=>'2026-12-31 21:00:00+00'];
expect44(!BookingDirectory::canCheckIn($b,$now) && BookingDirectory::canCheckIn($b,$slot),'Baghdad midnight');
echo "PASS phone, split stock, atomic shortage, sample scope, quota and Baghdad midnight\n";
