<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminMessagesController extends Controller
{
    public function index(Request $request)
    {
        $archived = (int)$request->query('archived', 0);
        $search = trim((string)$request->query('search', ''));
        $page = max((int)$request->query('page', 1), 1);
        $perPage = min(max((int)$request->query('per_page', 20), 1), 100);
        $offset = ($page - 1) * $perPage;

        $filterSql = 'AND c.chat_archived = ?';
        $bindings = [$archived];
        if ($search !== '') {
            $filterSql .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR m.body LIKE ?)';
            $like = '%' . $search . '%';
            $bindings[] = $like;
            $bindings[] = $like;
            $bindings[] = $like;
            $bindings[] = $like;
        }

        // Get all customers with their latest message (if any)
        $itemsSql = 'SELECT c.id as customer_id, c.name, c.email, c.phone, c.chat_archived, c.created_at as customer_created_at,
                            m.sender, m.body, m.created_at as message_created_at
                     FROM customers c
                     LEFT JOIN messages m ON m.id = (
                         SELECT MAX(id) FROM messages WHERE customer_id = c.id
                     )
                     WHERE 1=1 ' . $filterSql . '
                     ORDER BY COALESCE(m.created_at, c.created_at) DESC
                     LIMIT ? OFFSET ?';

        $countSql = 'SELECT COUNT(*) as total
                     FROM customers c
                     WHERE 1=1 ' . $filterSql;

        $totalRow = DB::selectOne($countSql, $bindings);
        $items = DB::select($itemsSql, array_merge($bindings, [$perPage, $offset]));

        return response()->json([
            'success' => true,
            'items' => $items,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => (int)($totalRow->total ?? 0),
                'last_page' => (int)ceil(((int)($totalRow->total ?? 0)) / max($perPage, 1)),
            ],
        ]);
    }

    public function show(int $customerId)
    {
        $items = DB::table('messages')
            ->select('id', 'customer_id', 'sender', 'body', 'created_at')
            ->where('customer_id', $customerId)
            ->orderBy('id')
            ->get();

        return response()->json(['success' => true, 'items' => $items]);
    }

    public function popup(int $customerId)
    {
        $customer = DB::table('customers')->select('name')->where('id', $customerId)->first();
        if (!$customer) {
            abort(404, 'Cliente não encontrado');
        }

        return view('chat-popup', [
            'customerId' => $customerId,
            'customerName' => $customer->name ?? 'Cliente'
        ]);
    }

    public function store(Request $request)
    {
        $customerId = (int)$request->input('customer_id', 0);
        $text = trim((string)$request->input('body', ''));

        if ($customerId <= 0 || $text === '') {
            return response()->json(['success' => false, 'message' => 'Dados invalidos.'], 400);
        }

        DB::table('messages')->insert([
            'customer_id' => $customerId,
            'sender' => 'admin',
            'body' => $text,
        ]);

        return response()->json(['success' => true]);
    }

    public function archive(Request $request, int $customerId)
    {
        $archived = (int)$request->input('archived', 1);
        DB::table('customers')->where('id', $customerId)->update(['chat_archived' => $archived]);

        return response()->json(['success' => true]);
    }

    public function destroy(int $customerId)
    {
        DB::table('messages')->where('customer_id', $customerId)->delete();

        return response()->json(['success' => true]);
    }

    public function report(int $customerId)
    {
        require base_path('lib/fpdf.php');

        $customer = DB::table('customers')->select('name', 'email', 'phone')->where('id', $customerId)->first();
        $rows = DB::table('messages')
            ->select('sender', 'body', 'created_at')
            ->where('customer_id', $customerId)
            ->orderBy('id')
            ->get();

        $pdf = new \FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, utf8_decode('Relatorio para Exclusao de Conversa'), 0, 1);
        $pdf->Cell(0, 8, utf8_decode('Cliente: ' . ($customer->name ?? 'N/A')), 0, 1);
        $pdf->Cell(0, 8, utf8_decode('Email: ' . ($customer->email ?? 'N/A')), 0, 1);
        $pdf->Cell(0, 8, utf8_decode('Telefone: ' . ($customer->phone ?? 'N/A')), 0, 1);
        $pdf->Ln(4);

        foreach ($rows as $row) {
            $line = sprintf('[%s] %s: %s', $row->created_at, strtoupper($row->sender), $row->body);
            foreach (explode("\n", wordwrap($line, 90)) as $chunk) {
                $pdf->Cell(0, 8, utf8_decode($chunk), 0, 1);
            }
        }

        return response($pdf->Output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="chat_' . $customerId . '.pdf"');
    }
}
