<?php
declare(strict_types=1);

final class PerlaClient
{
    public static function decode(string $data): array
    {
        if (strlen($data)<15) throw new RuntimeException('Status unvollständig');
        $v = unpack('Vraw/vquarter/vday/vdose/vcapacity/Cflags/Cmajor/Cminor',$data);
        $kg = (float)$v['raw']/($v['major']===2 ? 4000 : 1000);
        // Casa 22L 2.21 übermittelt bei Stufe 30/30 bis 52,5 kg, das Kapazitätsfeld nur ganze kg.
        $limit=$v['major']===2 && $v['minor']===21 && $v['capacity']===52 ? 52.5 : $v['capacity'];
        if (!$v['capacity'] || $kg>$limit) throw new RuntimeException('Unplausibler Salzstand');
        return ['RawSalt'=>$v['raw'],'Salt'=>$kg,'Capacity'=>$v['capacity'],'Level'=>min(100.0,round(100*$kg/$v['capacity'],1)),
            'Dose'=>$v['dose']/1000.0,'Alarm'=>(bool)($v['flags']&1),'Firmware'=>$v['major'].'.'.$v['minor'],
            'DayIndex'=>$v['day'],'QuarterIndex'=>$v['quarter']];
    }
}
