<?php require 'inc.php'; require 'roles.php'; exigir_admin();
$d=rows(q("SELECT numero,nome,linha,turno,estado,created_at FROM maquinistas ORDER BY nome")); $t=$_GET['t']??'csv';
if($t==='csv'){ logit('Exportação CSV'); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="maquinistas.csv"');
 echo "\xEF\xBB\xBF"; $o=fopen('php://output','w'); fputcsv($o,['Nº','Nome','Linha','Turno','Estado','Criado em'],';'); foreach($d as $r) fputcsv($o,array_map('metro_csv_cell',$r),';','"',''); exit; }
function metro_csv_cell($value): string
{
    $value = (string) $value;
    return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/u', $value) ? "'" . $value : $value;
}
function pdf($lines){
 $pages=array_chunk($lines,55); $o=[1=>"<</Type/Catalog/Pages 2 0 R>>",3=>"<</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>>"]; $kids=[]; $n=4;
 foreach($pages as $p){ $c="BT /F1 10 Tf 40 800 Td 14 TL\n";
  foreach($p as $l){ $l=iconv('UTF-8','windows-1252//TRANSLIT',$l); $l=strtr($l,['\\'=>'\\\\','('=>'\\(',')'=>'\\)']); $c.="($l) '\n"; } $c.="ET";
  $o[$n]="<</Length ".strlen($c).">>\nstream\n$c\nendstream"; $o[$n+1]="<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents $n 0 R/Resources<</Font<</F1 3 0 R>>>>>>"; $kids[]=($n+1)." 0 R"; $n+=2; }
 $o[2]="<</Type/Pages/Kids[".implode(' ',$kids)."]/Count ".count($kids).">>"; ksort($o); $out="%PDF-1.4\n"; $off=[];
 foreach($o as $i=>$b){ $off[]=strlen($out); $out.="$i 0 obj\n$b\nendobj\n"; }
 $x=strlen($out); $out.="xref\n0 ".(count($o)+1)."\n0000000000 65535 f \n"; foreach($off as $f) $out.=sprintf("%010d 00000 n \n",$f);
 return $out."trailer<</Size ".(count($o)+1)."/Root 1 0 R>>\nstartxref\n$x\n%%EOF"; }
logit('Exportação PDF'); $L=['Relatorio de Maquinistas - Metro do Porto','Gerado em '.date('d/m/Y H:i'),''];
foreach($d as $r) $L[]=sprintf('%-8s %-32s Linha %s  %-6s %s',$r['numero'],mb_substr($r['nome'],0,32),$r['linha'],$r['turno'],$r['estado']);
header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="maquinistas.pdf"'); echo pdf($L);
