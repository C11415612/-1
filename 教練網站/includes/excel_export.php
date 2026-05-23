<?php
/**
 * Excel 匯出函數庫
 * 使用 CSV 格式（UTF-8 with BOM），Excel 可直接開啟
 */

/**
 * 匯出資料為 Excel (CSV) 格式
 * @param array $data 二維陣列資料
 * @param array $headers 欄位標題
 * @param string $filename 檔案名稱（不含副檔名）
 */
function exportToExcel($data, $headers, $filename) {
    // 設定檔案名稱
    $filename = sanitizeFilename($filename) . '_' . date('YmdHis') . '.csv';
    
    // 設定 HTTP 標頭
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    // 開啟輸出串流
    $output = fopen('php://output', 'w');
    
    // 加入 UTF-8 BOM，讓 Excel 正確識別編碼
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // 寫入標題列
    fputcsv($output, $headers);
    
    // 寫入資料列
    foreach ($data as $row) {
        fputcsv($output, $row);
    }
    
    fclose($output);
    exit;
}

/**
 * 將值包裝為 Excel 純文字格式，避免科學記號
 * 用於電話、身分證等長數字欄位
 */
function excelText($value) {
    if ($value === '' || $value === null) return '';
    return '="' . str_replace('"', '""', $value) . '"';
}

/**
 * 清理檔案名稱
 */
function sanitizeFilename($filename) {
    // 移除特殊字元
    $filename = preg_replace('/[^a-zA-Z0-9\x{4e00}-\x{9fa5}_-]/u', '_', $filename);
    return $filename;
}

/**
 * 將資料庫結果轉換為匯出格式
 * @param array $records 資料庫查詢結果
 * @param array $fieldMap 欄位對應 ['db_field' => '顯示名稱']
 * @param callable $transformer 可選的資料轉換函數
 */
function prepareExportData($records, $fieldMap, $transformer = null) {
    $headers = array_values($fieldMap);
    $data = [];
    
    foreach ($records as $record) {
        $row = [];
        foreach (array_keys($fieldMap) as $field) {
            $value = $record[$field] ?? '';
            
            // 如果有轉換函數，使用它
            if ($transformer) {
                $value = $transformer($field, $value, $record);
            }
            
            $row[] = $value;
        }
        $data[] = $row;
    }
    
    return ['headers' => $headers, 'data' => $data];
}

/**
 * 格式化金額
 */
function formatMoney($amount) {
    return number_format((float)$amount, 2);
}

/**
 * 格式化日期時間
 */
function formatDateTime($datetime, $format = 'Y-m-d H:i:s') {
    if (empty($datetime)) return '';
    return date($format, strtotime($datetime));
}

/**
 * 格式化狀態
 */
function formatStatus($status, $statusMap) {
    return $statusMap[$status] ?? $status;
}
?>
