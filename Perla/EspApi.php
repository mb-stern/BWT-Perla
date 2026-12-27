<?php
declare(strict_types=1);

// ESPHome Native API, nur der benötigte Teil von esphome/components/api/api.proto.
// Protobuf-Felder bleiben Listen (wiederholte UUID-Hälften, Services und Merkmale).
final class BwtProto
{
    private static function number(int $n): string
    {
        if ($n<0) throw new InvalidArgumentException('Ungültige ESPHome-Anfrage');
        $out='';
        while ($n>=128) {
            $out.=chr(128|($n&127));
            $n>>=7;
        }
        return $out.chr($n);
    }

    public static function encode(array $fields): string
    {
        $out='';
        foreach ($fields as $id=>$v) {
            $out.=is_string($v)
                ? self::number(8*$id+2).self::number(strlen($v)).$v
                : self::number(8*$id).self::number($v);
        }
        return $out;
    }

    // PHP-Integer sind vorzeichenbehaftet. Bei UUIDs bleiben alle 64 Bits erhalten.
    private static function varint(string $buf,int &$p): int
    {
        $v=0;
        for ($shift=0;$shift<=63;$shift+=7) {
            if (!isset($buf[$p])) break;
            $b=ord($buf[$p++]);
            if ($shift===63 && $b>1) break;
            $v|=($b&127)<<$shift;
            if ($b<128) return $v;
        }
        throw new RuntimeException('ESPHome · ungültige Ganzzahl');
    }

    public static function decode(string $buf): array
    {
        $out=[];
        for ($p=0;$p<strlen($buf);) {
            $key=self::varint($buf,$p);
            if ($key<8) throw new RuntimeException('ESPHome · ungültiges Feld');
            if (($key&7)===0) {
                $value=self::varint($buf,$p);
            } else {
                $len=match($key&7) {
                    1=>8, 2=>self::varint($buf,$p), 5=>4,
                    default=>throw new RuntimeException('ESPHome · unbekannter Feldtyp')
                };
                if ($len<0 || $len>strlen($buf)-$p) throw new RuntimeException('ESPHome · Nachricht unvollständig');
                $value=substr($buf,$p,$len);
                $p+=$len;
            }
            $out[$key>>3][]=$value;
        }
        return $out;
    }

    public static function uuid(array $fields): string
    {
        $parts=$fields[1] ?? [];
        if (is_string($parts[0] ?? null)) {
            $bytes=$parts[0];
            $parts=[];
            for ($p=0;$p<strlen($bytes);) $parts[]=self::varint($bytes,$p);
        }
        return count($parts)===2 ? sprintf('%016x%016x',...$parts) : '';
    }
}

// Noise NNpsk0 gemäß https://developers.esphome.io/architecture/api/protocol_details/
// Eine kurzlebige Verbindung je Abruf. Kein Rückfall auf Klartext.
final class BwtEspApi
{
    private $socket;
    private string $tx;
    private string $rx;
    private int $sent=0;
    private int $received=0;
    private float $until;

    public static function supported(): bool
    {
        return PHP_INT_SIZE>=8 && function_exists('sodium_crypto_scalarmult') &&
            function_exists('sodium_crypto_aead_chacha20poly1305_ietf_encrypt') &&
            function_exists('sodium_crypto_aead_chacha20poly1305_ietf_decrypt');
    }

    public function __construct(string $host,string $key)
    {
        if (!self::supported()) {
            throw new RuntimeException('ESPHome benötigt 64-Bit-PHP mit Sodium in Symcon');
        }
        $psk=base64_decode(trim($key),true);
        if ($psk===false || strlen($psk)!==32) throw new InvalidArgumentException('ESPHome-API-Schlüssel prüfen (32 Byte in Base64)');
        if (!preg_match('/^[a-zA-Z0-9.-]+$/D',trim($host))) throw new InvalidArgumentException('ESP32-Hostname oder IPv4 ohne Port eingeben');
        $this->until=microtime(true)+26;
        $ctx=stream_context_create(['socket'=>['tcp_nodelay'=>true]]);
        $this->socket=@stream_socket_client('tcp://'.trim($host).':6053',$errno,$error,4,STREAM_CLIENT_CONNECT,$ctx);
        if (!$this->socket) throw new RuntimeException('ESP32 nicht erreichbar · Host und TCP 6053 prüfen');
        try {
            $this->handshake($psk);
        } catch (Throwable $e) {
            $this->close();
            throw new RuntimeException('ESPHome · verschlüsselte Verbindung fehlgeschlagen. API-Schlüssel und Firmware prüfen.');
        }
    }

    private static function derive(string $ck,string $input,int $count=2): array
    {
        // Noise-HKDF (RFC 5869, leeres info). Split verwendet leeres IKM.
        $prk=hash_hmac('sha256',$input,$ck,true);
        $previous='';
        $keys=[];
        for ($i=1;$i<=$count;$i++) {
            $keys[]=$previous=hash_hmac('sha256',$previous.chr($i),$prk,true);
        }
        return $keys;
    }

    private function handshake(string $psk): void
    {
        $ck=hash('sha256','Noise_NNpsk0_25519_ChaChaPoly_SHA256',true);
        $h=hash('sha256',$ck."NoiseAPIInit\0\0",true);
        [$ck,$mix]=self::derive($ck,$psk,3);
        $h=hash('sha256',$h.$mix,true);
        $secret=random_bytes(32);
        $pub=sodium_crypto_scalarmult_base($secret);
        $h=hash('sha256',$h.$pub,true);
        [$ck,$k]=self::derive($ck,$pub);
        $zero=str_repeat("\0",12);
        $tag=sodium_crypto_aead_chacha20poly1305_ietf_encrypt('',$h,$zero,$k);
        $h=hash('sha256',$h.$tag,true);
        $this->write("\1\0\0".pack('CnC',1,49,0).$pub.$tag);
        $end=microtime(true)+5;
        $hello=$this->frame($end);
        if (($hello[0] ?? '')!=="\1") throw new RuntimeException();
        $reply=$this->frame($end);
        if (strlen($reply)!==49 || $reply[0]!=="\0") throw new RuntimeException();
        $peer=substr($reply,1,32);
        $h=hash('sha256',$h.$peer,true);
        [$ck]=self::derive($ck,$peer);
        [$ck,$k]=self::derive($ck,sodium_crypto_scalarmult($secret,$peer));
        sodium_memzero($secret);
        if (sodium_crypto_aead_chacha20poly1305_ietf_decrypt(substr($reply,33),$h,$zero,$k)!=='') throw new RuntimeException();
        [$this->tx,$this->rx]=self::derive($ck,'');
    }

    private function write(string $data): void
    {
        stream_set_timeout($this->socket,2);
        while ($data!=='') {
            $n=@fwrite($this->socket,$data);
            if (!$n) throw new RuntimeException('ESPHome · Senden fehlgeschlagen');
            $data=substr($data,$n);
        }
    }

    private function take(int $n,float $end): string
    {
        $data='';
        while (strlen($data)<$n) {
            $left=(int)((min($this->until,$end)-microtime(true))*1000000);
            if ($left<=0) throw new RuntimeException('ESPHome · Zeitüberschreitung');
            stream_set_timeout($this->socket,intdiv($left,1000000),$left%1000000);
            $part=@fread($this->socket,$n-strlen($data));
            if ($part===false || $part==='') throw new RuntimeException('ESPHome · keine vollständige Antwort');
            $data.=$part;
        }
        return $data;
    }

    private function frame(float $end): string
    {
        $header=unpack('Ctype/nsize',$this->take(3,$end));
        if ($header['type']!==1) throw new RuntimeException('ESPHome · verschlüsselte API erforderlich');
        return $this->take($header['size'],$end);
    }

    public function send(int $type,array $fields=[]): void
    {
        $body=BwtProto::encode($fields);
        $frame=sodium_crypto_aead_chacha20poly1305_ietf_encrypt(
            pack('nn',$type,strlen($body)).$body,'',pack('VP',0,$this->sent++),$this->tx);
        $this->write(pack('Cn',1,strlen($frame)).$frame);
    }

    public function receive(float $end): ?array
    {
        $delay=(int)((min($this->until,$end)-microtime(true))*1000000);
        if ($delay<=0) return null;
        $read=[$this->socket];
        $w=$e=null;
        $ready=@stream_select($read,$w,$e,intdiv($delay,1000000),$delay%1000000);
        if ($ready===0) return null;
        if (!$ready) throw new RuntimeException('ESPHome · Verbindung unterbrochen');
        $data=sodium_crypto_aead_chacha20poly1305_ietf_decrypt(
            $this->frame($end),'',pack('VP',0,$this->received++),$this->rx);
        if ($data===false || strlen($data)<4) throw new RuntimeException('ESPHome · ungültige verschlüsselte Antwort');
        $header=unpack('ntype/nsize',$data);
        if ($header['size']!==strlen($data)-4) throw new RuntimeException('ESPHome · ungültige Nachrichtenlänge');
        return [$header['type'],BwtProto::decode(substr($data,4))];
    }

    public function close(): void
    {
        if (is_resource($this->socket)) fclose($this->socket);
    }
}
