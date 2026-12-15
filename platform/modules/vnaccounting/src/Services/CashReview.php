<?php

namespace Polirium\Modules\VnAccounting\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CashReview
{
    public function __construct(private VietnamLedger $ledger)
    {
    }

    public static function current(int $period)
    {
        return DB::table('vn_cash_reviews')->where('period_id',$period)->orderByDesc('id')->get()->unique('account');
    }

    private function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw ValidationException::withMessages(['ledger'=>$message]);
        }
    }

    public static function fingerprint(array $report): string
    {
        $lines = [];
        foreach ($report['movements'] as [$row,$in]) {
            $lines[] = [$row->id,$row->date,$row->reference,$row->debit,$row->credit,(string)$row->amount];
        }
        sort($lines);

        return hash('sha256',json_encode([$report['opening'],$report['running'],$lines],JSON_THROW_ON_ERROR));
    }

    public function issue(object $book, object $period): ?string
    {
        if (!Schema::hasTable('vn_cash_reviews')) {
            return null;
        }
        foreach (self::current($period->id) as $review) {
            if (!$review->approved_at) {
                return "TK $review->account còn chờ duyệt đối chiếu.";
            }
            $report = (new JournalReport($this->ledger))->forMonth($book,$period,'cash',$review->account);
            if ($review->fingerprint!==self::fingerprint($report)) {
                return "TK $review->account đã thay đổi. Cần đối chiếu lại.";
            }
        }

        return null;
    }

    public function verifyFile(string $path, array $report): void
    {
        $expected = [];
        foreach ($report['movements'] as [$row,$in]) {
            $key = json_encode([$row->date,$row->reference,($in?'':'-').$row->amount],JSON_THROW_ON_ERROR);
            $expected[$key] = ($expected[$key] ?? 0)+1;
        }
        $file = new \SplFileObject($path);
        $file->setCsvControl(',', '"', '');
        $header = $file->fgetcsv();
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
        $this->check($header===['date','reference','amount'], 'Tệp cần ba cột date,reference,amount.');
        for ($i=2; !$file->eof(); $i++) {
            $row = $file->fgetcsv();
            if (!$row || $row===[null]) {
                continue;
            }
            $key = json_encode($row);
            $this->check(($expected[$key] ?? 0)>0, "Dòng $i trùng hoặc sai ngày, mã chứng từ hay số tiền.");
            $expected[$key]--;
        }
        $missing = array_sum($expected);
        $this->check(!$missing, "Sao kê thiếu $missing dòng so với sổ.");
    }

    public function change(object $book, object $period, int $actor, array $data): void
    {
        $account = $data['account'];
        $this->check($book->regime!=='TT152' && preg_match('/^11[12]\d{0,13}$/D',$account),'Chọn tài khoản tiền của doanh nghiệp.');
        $report = (new JournalReport($this->ledger))->forMonth($book,$period,'cash',$account);
        $this->check(isset($report['balances'][$account]), 'Không có tài khoản này trong sổ.');
        $hash = self::fingerprint($report);
        if (isset($data['review'])) {
            $row = self::current($period->id)->firstWhere('account',$account);
            $this->check($row && $row->id==$data['review'] && !$row->approved_at && $row->fingerprint===$hash,'Đối chiếu đã xử lý hoặc dữ liệu thay đổi.');
            $this->check($row->created_by!=$actor, 'Cần người khác xác nhận đối chiếu.');
            DB::table('vn_cash_reviews')->where('id',$row->id)->update(['approved_by'=>$actor,'approved_at'=>now()]);

            return;
        }
        $delta = bcsub($data['balance'],$report['running'],0);
        $this->check($delta==='0',"Chênh lệch $delta đồng so với sổ. Kiểm tra trước khi trình.");
        $fileHash = null;
        if (str_starts_with($account,'112')) {
            $this->check(isset($data['statement']), 'Cần tệp sao kê ngân hàng.');
            $path = $data['statement']->getRealPath();
            $this->verifyFile($path,$report);
            $fileHash = hash_file('sha256',$path);
        }
        DB::table('vn_cash_reviews')->insert(['period_id'=>$period->id,'account'=>$account,
            'balance'=>$data['balance'],'reference'=>$data['reference'],'fingerprint'=>$hash,
            'file_hash'=>$fileHash,'created_by'=>$actor,'created_at'=>now()]);
    }
}
