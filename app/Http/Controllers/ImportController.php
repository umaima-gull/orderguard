<?php

namespace App\Http\Controllers;

use App\Services\OrderImporter;
use App\Support\CurrentStore;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ImportController extends Controller
{
    private const MAX_ROWS = 500;
    private const HEADERS = ['order_id', 'order_number', 'customer_name', 'phone', 'email', 'address', 'city', 'country',
                             'product', 'sku', 'quantity', 'price', 'total', 'payment_method', 'placed_at'];

    public function index()
    {
        return view('import.index', ['headers' => self::HEADERS, 'max' => self::MAX_ROWS]);
    }

    public function sample()
    {
        return response()->streamDownload(function () {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, self::HEADERS);
            fputcsv($o, ['CSV-1001', '#CSV-1001', 'Ali Raza', '0300 1112233', '', 'House 5, Street 2', 'Lahore', 'PK', 'Smartwatch', 'SW-001', 1, 6500, 6500, 'cod', now()->format('Y-m-d H:i')]);
            fputcsv($o, ['CSV-1002', '#CSV-1002', 'Sana Malik', '0321 4445566', '', 'Flat 3, Block B', 'Karachi', 'PK', 'Glow Serum', 'SR-001', 2, 2100, 4200, 'cod', now()->format('Y-m-d H:i')]);
            fclose($o);
        }, 'orderguard-sample-orders.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request, OrderImporter $importer)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:2048']);
        $store = CurrentStore::get();

        $fh = fopen($request->file('file')->getRealPath(), 'r');
        $head = fgetcsv($fh);
        if (!$head) {
            return back()->withErrors(['file' => 'The file is empty.']);
        }

        // Header names: lower-case, BOM removed
        $head = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $head);
        $missing = array_diff(['order_id', 'customer_name', 'product', 'quantity', 'price'], $head);
        if ($missing) {
            return back()->withErrors(['file' => 'Missing required column(s): ' . implode(', ', $missing) . '. Download the sample file.']);
        }

        // Group rows by order_id so multi-item orders work
        $orders = [];
        $errors = [];
        $line = 1;
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) continue;
            if (count($orders) + count($errors) >= self::MAX_ROWS * 2) break;

            $r = array_combine($head, array_pad(array_slice($row, 0, count($head)), count($head), null));
            $r = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r);

            $problem = $this->check($r);
            if ($problem) {
                $errors[] = ['line' => $line, 'order' => $r['order_id'] ?? '', 'message' => $problem];
                continue;
            }

            $id = $r['order_id'];
            $orders[$id]['rows'][] = $r;
            $orders[$id]['line'] = $orders[$id]['line'] ?? $line;
        }
        fclose($fh);

        if (count($orders) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Too many orders. The limit is ' . self::MAX_ROWS . ' per file.']);
        }

        $created = $updated = 0;
        $results = [];
        foreach ($orders as $id => $group) {
            try {
                $first = $group['rows'][0];
                $items = array_map(fn ($r) => [
                    'sku' => $r['sku'] ?? null, 'name' => $r['product'],
                    'qty' => (int) $r['quantity'], 'price' => (float) $r['price'],
                ], $group['rows']);
                $sum = array_sum(array_map(fn ($i) => $i['qty'] * $i['price'], $items));
                $total = isset($first['total']) && $first['total'] !== '' ? (float) $first['total'] : $sum;

                $exists = \App\Models\Order::where('external_order_id', (string) $id)->exists();

                $order = $importer->import($store, 'manual', [
                    'external_id' => (string) $id,
                    'number'      => ($first['order_number'] ?? '') ?: '#' . $id,
                    'cod'         => strtolower($first['payment_method'] ?? 'cod') !== 'prepaid',
                    'subtotal'    => $sum, 'discount' => max(0, $sum - $total), 'total' => $total,
                    'currency'    => null, 'customer_ext' => null,
                    'name'        => $first['customer_name'],
                    'phone'       => ($first['phone'] ?? '') ?: null,
                    'phone_norm'  => $this->normalize($first['phone'] ?? null),
                    'email'       => ($first['email'] ?? '') ?: null,
                    'address1'    => ($first['address'] ?? '') ?: null, 'address2' => null,
                    'city'        => ($first['city'] ?? '') ?: null, 'state' => null, 'zip' => null,
                    'country'     => ($first['country'] ?? '') ? strtoupper(substr($first['country'], 0, 2)) : null,
                    'ip'          => null,
                    'placed_at'   => ($first['placed_at'] ?? '') ? Carbon::parse($first['placed_at']) : now(),
                    'items'       => $items,
                ]);

                $exists ? $updated++ : $created++;
                $results[] = ['order' => $order->order_number, 'customer' => $order->customer_name,
                              'score' => $order->fresh()->risk_score, 'level' => $order->fresh()->risk_level];
            } catch (\Throwable $e) {
                $errors[] = ['line' => $group['line'], 'order' => $id, 'message' => 'Could not import: ' . $e->getMessage()];
            }
        }

        return view('import.result', compact('created', 'updated', 'errors', 'results'));
    }

    private function check(array $r): ?string
    {
        if (($r['order_id'] ?? '') === '')      return 'order_id is required.';
        if (strlen($r['order_id']) > 100)       return 'order_id is too long.';
        if (($r['customer_name'] ?? '') === '') return 'customer_name is required.';
        if (($r['product'] ?? '') === '')       return 'product is required.';
        if (!ctype_digit((string) ($r['quantity'] ?? '')) || (int) $r['quantity'] < 1) return 'quantity must be a whole number, 1 or more.';
        if (!is_numeric($r['price'] ?? null) || (float) $r['price'] < 0) return 'price must be a number.';
        if (($r['total'] ?? '') !== '' && !is_numeric($r['total'])) return 'total must be a number.';
        if (($r['email'] ?? '') !== '' && !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) return 'email is not valid.';
        if (($r['payment_method'] ?? '') !== '' && !in_array(strtolower($r['payment_method']), ['cod', 'prepaid'], true)) return 'payment_method must be cod or prepaid.';
        if (($r['placed_at'] ?? '') !== '') {
            try { Carbon::parse($r['placed_at']); } catch (\Throwable $e) { return 'placed_at is not a valid date.'; }
        }
        return null;
    }

    private function normalize(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', $phone ?? '');
        if ($d === '') return null;
        if (str_starts_with($d, '0')) $d = '92' . substr($d, 1);

        return substr($d, 0, 20);
    }
}