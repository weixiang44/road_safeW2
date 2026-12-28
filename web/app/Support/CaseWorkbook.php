<?php

namespace App\Support;

// A single Excel worksheet. Inline text cells keep names literal, even if they start with "=".
final class CaseWorkbook
{
    public static function make(array $d): string
    {
        $rows = [
            ['RoadSafe Melaka', 'Case analysis'], ['Generated', $d['now']->format('Y-m-d H:i T')],
            ['Prepared by', $d['author']], ['Reporting period', $d['period']],
            ['Cases opened', $d['opened']], ['Cases closed', $d['closed']],
            ['Mean time to close (days)', $d['average'] ?? 'No closures'],
            ['Date issues', $d['invalid']], [], ['Month', 'Opened', 'Closed'],
        ];
        foreach ($d['trend'] as $month => $v) {
            $rows[] = [$month, $v['Opened'], $v['Closed']];
        }
        foreach (['resolution' => 'Time to close in period', 'status' => 'Current status',
            'age' => 'Age of active cases today'] as $key => $title) {
            $rows[] = [];
            $rows[] = [$title, 'Cases'];
            foreach ($d[$key] as $name => $value) {
                $rows[] = [$name, $value];
            }
        }
        $rows[] = ['Active today', $d['active']];
        $rows[] = ['Open at least '.$d['days'].' days', $d['review']];
        $rows[] = ['No active assignment', $d['unassigned']];
        $rows[] = [];
        $rows[] = ['Officer today', 'Lead', 'Other', 'Total'];
        foreach ($d['work'] as $name => $v) {
            $rows[] = [(string) $name, $v['Lead'], $v['Other'], array_sum($v)];
        }

        $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols><col min="1" max="2" width="36" customWidth="1"/>'
            .'<col min="3" max="4" width="16" customWidth="1"/></cols><sheetData>';
        foreach ($rows as $i => $row) {
            $xml .= '<row r="'.($i + 1).'">';
            foreach ($row as $j => $value) {
                $ref = chr(65 + $j).($i + 1);
                $xml .= is_string($value)
                    ? '<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars($value, ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8').'</t></is></c>'
                    : '<c r="'.$ref.'"><v>'.$value.'</v></c>';
            }
            $xml .= '</row>';
        }

        $path = storage_path('app/analysis-'.bin2hex(random_bytes(16)).'.zip');
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        try {
            $zip = new \PharData($path);
            $zip['[Content_Types].xml'] = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>';
            $zip['_rels/.rels'] = $rels.'<Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>';
            $zip['xl/workbook.xml'] = '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="'.$rel.'">'
                .'<sheets><sheet name="Case analysis" sheetId="1" r:id="rId1"/></sheets></workbook>';
            $zip['xl/_rels/workbook.xml.rels'] = $rels.'<Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';
            $zip['xl/worksheets/sheet1.xml'] = $xml.'</sheetData></worksheet>';
            unset($zip);

            return $path;
        } catch (\Throwable $error) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }
}