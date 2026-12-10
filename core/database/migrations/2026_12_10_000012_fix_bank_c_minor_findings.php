<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bank C minor audit fixes, 2026-12-10 (approved by Asif after
 * the audit report). Three photo-verified corrections:
 *  - Question #110 (id 113): the title dropped "AAA"; the photo
 *    reads "The AAA server must not be used for the user
 *    authentication method."
 *  - Question #143 (id 146): the title repeats "(Choose one
 *    answer)" after the question line; the photo has it only
 *    once, at the very end of the interface output.
 *  - Question #104 (id 107): options A and D carry second lines
 *    in the photo ("enable secret 0 NA!2$cc" and "enable
 *    password level 5 NA!2$cc") that the stored texts drop or
 *    garble; both are restored as newline second lines, the
 *    format 61 other stored options already use. The password
 *    itself was zoom-verified as NA!2$cc, unchanged.
 * Every update is guarded by the exact audited current value.
 */
return new class extends Migration {
    public function up(): void
    {
        $spec = json_decode(self::specJson(), true);

        foreach ($spec['titles'] as $id => $fix) {
            $current = DB::table('questions')->where('id', (int) $id)->value('title');
            if ($current === $fix['old']) {
                DB::table('questions')->where('id', (int) $id)->update(['title' => $fix['new']]);
            }
        }

        foreach ($spec['options'] as $id => $fix) {
            $current = DB::table('options')->where('id', (int) $id)->value('title');
            if ($current === $fix['old']) {
                DB::table('options')->where('id', (int) $id)->update(['title' => $fix['new']]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: the photo-exact texts stay.
    }

    private static function specJson(): string
    {
        return <<<'JSON'
{
    "titles": {
        "113": {
            "old": "Refer to the exhibit. Users will be using a configured secret key and SSID and must have a secured key hashing algorithm configured. The server must not be used for the user authentication method. Which action completes the task? (Choose one answer)",
            "new": "Refer to the exhibit. Users will be using a configured secret key and SSID and must have a secured key hashing algorithm configured. The AAA server must not be used for the user authentication method. Which action completes the task? (Choose one answer)"
        },
        "146": {
            "old": "Which interface condition is occurring in this output? (Choose one answer)\n\nR48# show interface fa0/0\nFastEthernet0/0 is up, line protocol is up\nHardware is DEC21140, address is ca02.7788.0000 (bia ca02.7788.0000)\nDescription: amsterdam subnet\nInternet address is 10.32.102.2/30\nMTU 1500 bytes, BW 100000 Kbit/sec, DLY 100 usec\nreliability 255/255, txload 255/255, rxload 255/255\nEncapsulation ARPA, loopback not set\nKeepalive interval (30 secs)\nFull duplex, 100 Mb/s, 100BaseTX/FX\nARP type: ARPA, ARP Timeout 4/4/0/0\nLast input 00:00:01, output 00:00:00, output hang never\nLast clearing of \"show interface\" counters 00:00:18\nInput queue: 0/3000/0 (size/max/drops/flushes), Total output drops: 0\nQueueing strategy: fifo\nOutput queue: 0/300 (size/max)\n30 second input rate 255000000 bits/sec, 18 packets/sec\n30 second output rate 255000000 bits/sec, 18 packets/sec\n7331 packets input, 7101162 bytes\nReceived 267 broadcasts (0 IP multicasts)\n0 runts, 0 giants, 0 throttles\n0 input errors, 0 CRC, 0 frame, 0 overrun, 0 ignored\n0 watchdog\n0 input packets with dribble condition detected\n3927 packets output, 1444043 bytes, 0 underruns\n0 output errors, 0 collisions, 0 interface resets\n0 unknown protocol drops\n0 babbles, 0 late collision, 0 deferred\n0 lost carrier, 0 no carrier\n0 output buffer failures, 0 output buffers swapped out (Choose one answer)",
            "new": "Which interface condition is occurring in this output?\n\nR48# show interface fa0/0\nFastEthernet0/0 is up, line protocol is up\nHardware is DEC21140, address is ca02.7788.0000 (bia ca02.7788.0000)\nDescription: amsterdam subnet\nInternet address is 10.32.102.2/30\nMTU 1500 bytes, BW 100000 Kbit/sec, DLY 100 usec\nreliability 255/255, txload 255/255, rxload 255/255\nEncapsulation ARPA, loopback not set\nKeepalive interval (30 secs)\nFull duplex, 100 Mb/s, 100BaseTX/FX\nARP type: ARPA, ARP Timeout 4/4/0/0\nLast input 00:00:01, output 00:00:00, output hang never\nLast clearing of \"show interface\" counters 00:00:18\nInput queue: 0/3000/0 (size/max/drops/flushes), Total output drops: 0\nQueueing strategy: fifo\nOutput queue: 0/300 (size/max)\n30 second input rate 255000000 bits/sec, 18 packets/sec\n30 second output rate 255000000 bits/sec, 18 packets/sec\n7331 packets input, 7101162 bytes\nReceived 267 broadcasts (0 IP multicasts)\n0 runts, 0 giants, 0 throttles\n0 input errors, 0 CRC, 0 frame, 0 overrun, 0 ignored\n0 watchdog\n0 input packets with dribble condition detected\n3927 packets output, 1444043 bytes, 0 underruns\n0 output errors, 0 collisions, 0 interface resets\n0 unknown protocol drops\n0 babbles, 0 late collision, 0 deferred\n0 lost carrier, 0 no carrier\n0 output buffer failures, 0 output buffers swapped out (Choose one answer)"
        }
    },
    "options": {
        "457": {
            "old": "A. username CCUser privilege 15 password NA!2$cc",
            "new": "A. username CCUser privilege 15 password NA!2$cc\nenable secret 0 NA!2$cc"
        },
        "460": {
            "old": "D. username CCUser password NA!2$cc, enable secret NA!2$cc",
            "new": "D. username CCUser password NA!2$cc\nenable password level 5 NA!2$cc"
        }
    }
}
JSON;
    }
};
