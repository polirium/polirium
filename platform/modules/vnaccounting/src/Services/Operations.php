<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Operations
{
    public const TABS = ['assets'=>'Tài sản cố định','tools'=>'Công cụ dụng cụ','costing'=>'Giá thành','forex'=>'Ngoại tệ'];

    public function __construct(private VietnamLedger $ledger)
    {
    }

    private static function check(bool $ok, string $error): void
    {
        if (!$ok) {
            throw ValidationException::withMessages(['ledger'=>$error]);
        }
    }

    public static function records(object $book, string $type)
    {
        return DB::table('vn_operations as o')->join('vn_books as b','b.id','=','o.book_id')
            ->join('vn_entries as e','e.id','=','o.entry_id')
            ->where('b.branch_id',$book->branch_id)->where('b.entity',$book->entity)
            ->where('b.regime',$book->regime)->where('o.type',$type)->whereNull('e.discarded_at')
            ->whereNotExists(fn ($q)=>$q->from('vn_entries as r')->whereColumn('r.reversal_of','e.id')->whereNull('r.discarded_at'))
            ->select('o.*','e.reference','e.posted_at','e.amount','e.description','e.created_by','e.posted_by')
            ->orderBy('o.date')->orderBy('o.id');
    }

    // Cumulative rounding ensures that the final instalment clears the carrying amount.
    public static function allocation(array $v, string $ym): int
    {
        $start = new \DateTimeImmutable($v['date']);
        $current = new \DateTimeImmutable($ym.'-01');
        $index = ((int)$current->format('Y')-(int)$start->format('Y'))*12 + $current->format('n')-$start->format('n');
        $days = (int)$start->format('t');
        $term = $v['months']*$days;
        $total = $v['amount'];
        $through = static function ($n) use ($term,$total,$start,$days) {
            $units = min($term,max(0,($n+1)*$days-($start->format('j')-1)));
            return (int)bcdiv(bcadd(bcmul($total,$units,0),intdiv($term,2),0),$term,0);
        };

        return $through($index)-$through($index-1);
    }

    public static function converted(string $foreign, string $rate): int
    {
        $result = bcadd(bcmul($foreign,$rate,10),'0.5',0);
        self::check($result>0 && strlen($result)<=17,'Giá trị quy đổi ngoài giới hạn.');

        return (int)$result;
    }

    public static function productCost(array $data): array
    {
        $total = $data['opening']+$data['material']+$data['labour']+$data['overhead']-$data['ending']-$data['recovery'];
        self::check($total>0 && $data['units']>0,'Kiểm tra dở dang, thu hồi và sản lượng.');

        return [$total,bcdiv($total,$data['units'],4)];
    }

    public static function due(object $book, string $ym): array
    {
        $due = [];
        foreach (['assets','tools'] as $type) {
            $groups = self::records($book,$type)->where('o.date','<=',date('Y-m-t',strtotime($ym.'-01')))->get()->groupBy('code');
            foreach ($groups as $code=>$rows) {
                $root = $rows->first();
                $v = json_decode($root->details,true);
                $pending = $rows->first(fn ($entry)=>!$entry->posted_at);
                if ($pending) {
                    $due[$type][$code] = ['month'=>substr($pending->date,0,7),'amount'=>$pending->amount,'name'=>$v['name'],'pending'=>true];
                    continue;
                }
                if ($v['step']!=='new' || json_decode($rows->last()->details,true)['step']==='retire') {
                    continue;
                }
                $months = $rows->skip(1)->mapWithKeys(fn ($r)=>[substr($r->date,0,7)=>true]);
                $lastMonth = date('Y-m',strtotime(substr($root->date,0,7).'-01 +'.$v['months'].' months'));
                for ($m=substr($root->date,0,7);$m<=min($ym,$lastMonth);$m=date('Y-m',strtotime($m.'-01 +1 month'))) {
                    $charge = self::allocation($v,$m);
                    if ($charge && !isset($months[$m])) {
                        $due[$type][$code] = ['month'=>$m,'amount'=>$charge,'name'=>$v['name']];
                        break;
                    }
                }
            }
        }

        return $due;
    }

    public function checkCost(object $book, object $period, int $amount): void
    {
        $report = (new JournalReport($this->ledger))->forMonth($book,$period,'accounts','154');
        self::check(bccomp($report['running'],(string)$amount,0)>=0,'Số dư TK 154 không đủ. Kiểm tra chi phí đã ghi sổ và dở dang.');
    }

    public function create(object $book, int $month, int $actor, array $v): void
    {
        DB::transaction(function () use ($book,$month,$actor,$v) {
            self::check($book->regime!=='TT152' && isset(self::TABS[$v['type']]),'Cần sổ doanh nghiệp.');
            DB::table('vn_books')->where('branch_id',$book->branch_id)->orderBy('id')->lockForUpdate()->get();
            $period = $this->ledger->period($book,$month)->lockForUpdate()->firstOrFail();
            $ym = sprintf('%04d-%02d',$book->year,$month);
            self::check(!$period->closed_at && !$this->ledger->entries($period->id)->where('source_key','closing:'.$period->id)->exists(),'Kỳ đã khóa hoặc kết chuyển.');
            $type = $v['type'];
            $code = strtoupper($v['code']);
            $history = self::records($book,$type)->where('o.code',$code)->get();
            $first = $history->first();
            $lines = [];
            $add = static function ($debit,$credit,$amount) use (&$lines) {
                if ($amount>0) {
                    $lines[] = compact('debit','credit','amount');
                }
            };
            if ($v['step']==='new') {
                self::check(!$first,'Mã nghiệp vụ đã sử dụng.');
                self::check(substr($v['date'],0,7)===$ym,'Ngày ngoài kỳ.');
                if ($type==='costing') {
                    [$total,$v['unit_cost']] = self::productCost($v);
                    $this->checkCost($book,$period,$total);
                    $add('155','154',$total);
                } elseif ($type==='forex') {
                    $v['amount'] = self::converted($v['foreign'],$v['rate']);
                    self::check($v['debit']!==$v['credit'],'Hai tài khoản phải khác nhau.');
                    $add($v['debit'],$v['credit'],$v['amount']);
                } else {
                    self::check(!DB::table('vn_periods')->where('book_id',$book->id)->where('month','>',$month)->whereNotNull('closed_at')->exists(),'Đã có kỳ sau khóa sổ.');
                    self::check(in_array($v['expense'],$book->regime==='TT133'?['154','6421','6422']:['154','641','642'],true),'Chọn tài khoản chi phí đúng chế độ.');
                    self::check($v['amount']>=$v['months'],'Giá trị thấp hơn số tháng phân bổ.');
                    $add($type==='assets'?'211':'242',$v['credit'],$v['amount']);
                }
            } else {
                self::check($first && $first->posted_at && $history->last()->posted_at,'Cần duyệt chứng từ gốc và các kỳ trước.');
                $base = json_decode($first->details,true);
                $v['name'] = $base['name'];
                if ($v['step']==='retire') {
                    self::check(in_array($type,['assets','tools']) && $v['date']>=$history->last()->date
                        && json_decode($history->last()->details,true)['step']!=='retire','Không thể ghi giảm thẻ này.');
                    $allocated = $history->skip(1)->sum('amount');
                    self::check($allocated==$base['amount'],'Chỉ ghi giảm thẻ đã phân bổ hết.');
                    self::check($type==='assets','Công cụ đã hết phân bổ không cần bút toán ghi giảm.');
                    $add('214','211',$allocated);
                } elseif ($type==='forex') {
                    self::check($v['step']==='settle' && count($history)===1 && $v['date']>=$first->date,'Khoản mục đã tất toán hoặc sai ngày.');
                    $paid = self::converted($base['foreign'],$v['rate']);
                    $original = $base['amount'];
                    $receivable = $base['debit']==='131';
                    self::check($receivable || $base['credit']==='331','Chỉ tất toán phải thu hoặc phải trả.');
                    $v['difference'] = $receivable ? $paid-$original : $original-$paid;
                    $add($receivable?'1122':'331',$receivable?'131':'1122',min($paid,$original));
                    $add($receivable?'1122':'331','515',$v['difference']);
                    $add('635',$receivable?'131':'1122',-$v['difference']);
                } else {
                    self::check(in_array($type,['assets','tools']) && $v['step']==='charge','Sai loại phân bổ.');
                    $due = self::due($book,$ym)[$type][$code] ?? null;
                    self::check($due && empty($due['pending']) && $due['month']===$ym,'Không đến hạn hoặc còn thiếu kỳ trước.');
                    $v['date'] = date('Y-m-t',strtotime($ym.'-01'));
                    $add($base['expense'],$type==='assets'?'214':'242',$due['amount']);
                }
            }
            if (($v['credit'] ?? '')==='331' && $type!=='forex') {
                self::check(trim($v['vendor'] ?? '')!=='','Cần tên nhà cung cấp để theo dõi TK 331.');
            }
            $description = self::TABS[$type].' · '.$code.' · '.$v['name'];
            $reference = strtoupper(substr($type,0,3)).'-'.$code.'-'.strtoupper($v['step']).'-'.bin2hex(random_bytes(3));
            $this->ledger->change($book,$month,$actor,'draft',[
                'kind'=>'other','reference'=>$reference,'description'=>$description,'lines'=>$lines,
                'partner'=>$type==='forex'?$v['name']:(($v['credit'] ?? '')==='331'?$v['vendor']:null),'date'=>$v['date'],'amount'=>array_sum(array_column($lines,'amount')),
            ]);
            DB::table('vn_operations')->insert([
                'book_id'=>$book->id,'entry_id'=>$this->ledger->entries($period->id)->where('reference',$reference)->value('id'),
                'date'=>$v['date'],'details'=>json_encode($v,JSON_THROW_ON_ERROR),'code'=>$code,'type'=>$type,
            ]);
        });
    }
}
