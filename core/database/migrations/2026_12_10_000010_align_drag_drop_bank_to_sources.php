<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Drag & Drop bank: align every paraphrased question to its
 * original source photo, 2026-12-10. A full audit of all 21
 * Drag & Drop questions against original_sources/d{n}.png found
 * the correctMatches pairings right everywhere, but the titles,
 * item texts, target names and item order rewritten on entry in
 * 17 questions (plus the d13 title suffix; d13's answer_data was
 * aligned by migration 2026_12_09_000009). Only d7, d12 and d15
 * were photo-exact. This migration replaces title and
 * answer_data with the photo-exact content for the 17 questions,
 * the d13 title, and the two Duplicate-bank copies of d9/d18
 * (ids 247/248), which carry copies of the same data.
 *
 * Every row is guarded by its audited current title: a row whose
 * title no longer matches the audited state is left untouched,
 * and a row already holding the new content is skipped, so the
 * migration is safe to run once against the audited data.
 */
return new class extends Migration {
    public function up(): void
    {
        $spec = json_decode(self::specJson(), true);

        foreach ($spec as $id => $fix) {
            $row = DB::table('questions')->where('id', (int) $id)->first(['title', 'answer_data']);
            if (!$row) {
                continue;
            }

            $newData = $fix['answer_data'] === null
                ? null
                : json_encode($fix['answer_data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $already = $row->title === $fix['title']
                && ($newData === null || json_decode((string) $row->answer_data, true) == $fix['answer_data']);
            if ($already) {
                continue;
            }

            if ($row->title !== $fix['old_title']) {
                continue;
            }

            $update = ['title' => $fix['title']];
            if ($newData !== null) {
                $update['answer_data'] = $newData;
            }

            DB::table('questions')->where('id', (int) $id)->update($update);
        }
    }

    public function down(): void
    {
        // Intentionally a no-op: the photo-exact content stays.
    }

    private static function specJson(): string
    {
        return <<<'JSON'
{
    "211": {
        "old_title": "Drag and drop the attack mitigation techniques from the left onto the types of attack that they mitigate on the right.",
        "title": "Drag and drop the attack-mitigation techniques from the left onto the types of attack that they mitigate on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "802.1Q double-tagging VLAN-hopping attack",
                "switch-spoofing VLAN-hopping attack",
                "man-in-the-middle spoofing attack"
            ],
            "targets": [
                "disable the Dynamic Trunking Protocol",
                "configure the DHCP snooping feature",
                "configure the native VLAN with a nondefault VLAN ID"
            ],
            "correctMatches": {
                "disable the Dynamic Trunking Protocol": "switch-spoofing VLAN-hopping attack",
                "configure the DHCP snooping feature": "man-in-the-middle spoofing attack",
                "configure the native VLAN with a nondefault VLAN ID": "802.1Q double-tagging VLAN-hopping attack"
            }
        }
    },
    "212": {
        "old_title": "Refer to the exhibit. Drag and drop the subnet masks from the left onto the corresponding subnets on the right. Not all subnet masks are used.",
        "title": "Refer to the exhibit. Drag and drop the subnet masks from the left onto the corresponding subnets on the right. Not all subnet masks are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "255.255.248.0",
                "255.255.255.128",
                "255.255.255.224",
                "255.255.255.240",
                "255.255.255.248",
                "255.255.255.252"
            ],
            "targets": [
                "10.10.13.0",
                "10.10.13.128",
                "10.10.13.160",
                "10.10.13.252"
            ],
            "correctMatches": {
                "10.10.13.0": "255.255.255.128",
                "10.10.13.128": "255.255.255.240",
                "10.10.13.160": "255.255.255.248",
                "10.10.13.252": "255.255.255.252"
            }
        }
    },
    "213": {
        "old_title": "Drag and drop the characteristics from the left onto the corresponding wireless device types on the right. Not all characteristics are used.",
        "title": "Drag and drop the characteristics from the left onto the corresponding device types on the right. Not all characteristics are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "uses templates to implement QoS configuration",
                "transmits and receives radio signals",
                "requires a special adapter for PoE",
                "supplies user connection data within a device group",
                "configurable as a workgroup bridge"
            ],
            "targets": [
                "Access Point 1",
                "Access Point 2",
                "Wireless LAN Controller 1",
                "Wireless LAN Controller 2"
            ],
            "correctMatches": {
                "Access Point 1": "transmits and receives radio signals",
                "Access Point 2": "configurable as a workgroup bridge",
                "Wireless LAN Controller 1": "uses templates to implement QoS configuration",
                "Wireless LAN Controller 2": "supplies user connection data within a device group"
            }
        }
    },
    "214": {
        "old_title": "Drag and drop the media characteristics from the left onto the corresponding cable types on the right.",
        "title": "Drag and drop the characteristic from the left onto the cable type on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "comprised of shielded and unshielded twisted pairs",
                "comprised of insulated glass strands",
                "is affected by electrical and magnetic interference",
                "uses a single wavelength of light"
            ],
            "targets": [
                "copper 1",
                "copper 2",
                "single-mode fiber 1",
                "single-mode fiber 2"
            ],
            "correctMatches": {
                "copper 1": "comprised of shielded and unshielded twisted pairs",
                "copper 2": "is affected by electrical and magnetic interference",
                "single-mode fiber 1": "comprised of insulated glass strands",
                "single-mode fiber 2": "uses a single wavelength of light"
            }
        }
    },
    "215": {
        "old_title": "Drag and drop the AAA terms from the left onto the descriptions on the right.",
        "title": "Drag and drop the AAA terms from the left onto the descriptions on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "tracks activity",
                "verifies access rights",
                "verifies identity"
            ],
            "targets": [
                "accounting",
                "authentication",
                "authorization"
            ],
            "correctMatches": {
                "accounting": "tracks activity",
                "authorization": "verifies access rights",
                "authentication": "verifies identity"
            }
        }
    },
    "216": {
        "old_title": "Refer to the exhibit. A packet is destined for 192.168.20.100. Drag and drop the parameters of the destination route from the left onto the routing components on the right. Not all parameters are used.",
        "title": "Refer to the exhibit. A packet is destined for 192.168.20.100. Drag and drop the parameters of the destination route from the left onto the routing table components they represent on the right. Not all parameters are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "/28",
                "/29",
                "40",
                "90",
                "30",
                "/27",
                "110"
            ],
            "targets": [
                "Prefix",
                "AD",
                "Metric/Cost"
            ],
            "correctMatches": {
                "AD": "90",
                "Prefix": "/28",
                "Metric/Cost": "30"
            }
        }
    },
    "218": {
        "old_title": "Drag and drop the networking characteristics from the left to the corresponding architecture type on the right. Not all options are used.",
        "title": "Drag and drop the statements about networking from the left onto the corresponding networking types on the right. Not all statements are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "deploys a consistent configuration across multiple devices",
                "distributed control plane is needed",
                "requires a distributed management plane",
                "southbound APIs are used to apply configurations",
                "northbound APIs interact with end devices"
            ],
            "targets": [
                "Controller-Based Networking 1",
                "Controller-Based Networking 2",
                "Traditional Networking 1",
                "Traditional Networking 2"
            ],
            "correctMatches": {
                "Traditional Networking 1": "distributed control plane is needed",
                "Traditional Networking 2": "requires a distributed management plane",
                "Controller-Based Networking 1": "deploys a consistent configuration across multiple devices",
                "Controller-Based Networking 2": "southbound APIs are used to apply configurations"
            }
        }
    },
    "219": {
        "old_title": "Drag and drop the characteristics from the left onto the corresponding cable types on the right.",
        "title": "Drag and drop the characteristic from the left onto the cable type on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "supplies conduit for PoE implementations",
                "used for high-throughput over short distances",
                "transmits signals using pulses of light",
                "transmits data in the form of electronic signals"
            ],
            "targets": [
                "Copper 1",
                "Copper 2",
                "Multi-mode fiber 1",
                "Multi-mode fiber 2"
            ],
            "correctMatches": {
                "Copper 1": "transmits data in the form of electronic signals",
                "Copper 2": "supplies conduit for PoE implementations",
                "Multi-mode fiber 1": "used for high-throughput over short distances",
                "Multi-mode fiber 2": "transmits signals using pulses of light"
            }
        }
    },
    "220": {
        "old_title": "Drag and drop the transport layer descriptions from the left onto the corresponding transport layer protocols on the right.",
        "title": "Drag and drop the transport layer descriptions from the left onto the corresponding transport layer protocols that support them on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "delays data transmission if congestion is detected",
                "able to send data without requiring an established connection beforehand",
                "packets sent independently and received in no fixed order",
                "checks for errors and guarantees reception",
                "client confirms data delivery from the server",
                "supports broadcast and multicast traffic"
            ],
            "targets": [
                "TCP 1",
                "TCP 2",
                "TCP 3",
                "UDP 1",
                "UDP 2",
                "UDP 3"
            ],
            "correctMatches": {
                "TCP 1": "client confirms data delivery from the server",
                "TCP 2": "checks for errors and guarantees reception",
                "TCP 3": "delays data transmission if congestion is detected",
                "UDP 1": "able to send data without requiring an established connection beforehand",
                "UDP 2": "supports broadcast and multicast traffic",
                "UDP 3": "packets sent independently and received in no fixed order"
            }
        }
    },
    "221": {
        "old_title": "Drag and drop the configuration commands into the correct sequence to configure an enable secret on a Cisco router.",
        "title": "An engineer is configuring an encrypted password for the enable command on a router where the local user database has already been configured. Drag and drop the configuration commands from the left into the correct sequence on the right. Not all commands are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "configure terminal",
                "enable",
                "enable secret sh!f@4s",
                "exit",
                "line vty 0 4"
            ],
            "targets": [
                "first",
                "second",
                "third",
                "fourth"
            ],
            "correctMatches": {
                "first": "enable",
                "second": "configure terminal",
                "third": "enable secret sh!f@4s",
                "fourth": "exit"
            }
        }
    },
    "224": {
        "old_title": "Drag and drop the protocol advantages from the left onto the corresponding protocol types on the right. Not all advantages are used.",
        "title": "Drag and drop the protocol advantages from the left onto the corresponding types on the right. Not all advantages are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "capable of sending multicast transmissions",
                "transmits live and real-time data",
                "controls connections between sender and receiver",
                "guarantees packet delivery",
                "optimizes transmission rates to receiver",
                "uses stateful packet inspection"
            ],
            "targets": [
                "TCP1",
                "TCP2",
                "TCP3",
                "UDP1",
                "UDP2"
            ],
            "correctMatches": {
                "TCP1": "controls connections between sender and receiver",
                "TCP2": "optimizes transmission rates to receiver",
                "TCP3": "guarantees packet delivery",
                "UDP1": "capable of sending multicast transmissions",
                "UDP2": "transmits live and real-time data"
            }
        }
    },
    "226": {
        "old_title": "Drag and drop the AAA features from the left onto the corresponding AAA services on the right. Not all options are used.",
        "title": "Drag and drop the AAA features from the left onto the corresponding AAA security services on the right. Not all options are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "It determines what resources or commands a user or group can access.",
                "It uses a RADIUS server to allow user access.",
                "It limits which CLI commands a user can use.",
                "It logs the commands entered by an administrator.",
                "It verifies the user before granting access to the device."
            ],
            "targets": [
                "Authentication",
                "Authentication.",
                "Authorization",
                "Authorization."
            ],
            "correctMatches": {
                "Authorization": "It determines what resources or commands a user or group can access.",
                "Authentication": "It uses a RADIUS server to allow user access.",
                "Authorization.": "It limits which CLI commands a user can use.",
                "Authentication.": "It verifies the user before granting access to the device."
            }
        }
    },
    "227": {
        "old_title": "Drag and drop the functions of AAA supporting protocols from the left onto the protocols on the right.",
        "title": "Drag and drop the functions of AAA supporting protocols from the left onto the protocols on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "encrypts only the password when it sends an access request",
                "encrypts the entire body of the access-request packet",
                "separates all three AAA operations",
                "combines authentication and authorization",
                "uses TCP",
                "uses UDP"
            ],
            "targets": [
                "RADIUS 1",
                "RADIUS 2",
                "RADIUS 3",
                "TACACS+ 1",
                "TACACS+ 2",
                "TACACS+ 3"
            ],
            "correctMatches": {
                "RADIUS 1": "encrypts only the password when it sends an access request",
                "RADIUS 2": "combines authentication and authorization",
                "RADIUS 3": "uses UDP",
                "TACACS+ 1": "encrypts the entire body of the access-request packet",
                "TACACS+ 2": "separates all three AAA operations",
                "TACACS+ 3": "uses TCP"
            }
        }
    },
    "228": {
        "old_title": "Drag and drop the characteristics from the left onto the corresponding cable types on the right.",
        "title": "Drag and drop the characteristic from the left onto the cable type on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "contains a conductor, bedding, and sheathing",
                "has minimal light reflection as the signal travels down the core",
                "comprised of shielded or unshielded twisted pairs",
                "transmits signals using pulses of light"
            ],
            "targets": [
                "copper",
                "copper.",
                "single-mode fiber",
                "single-mode fiber."
            ],
            "correctMatches": {
                "copper": "contains a conductor, bedding, and sheathing",
                "copper.": "comprised of shielded or unshielded twisted pairs",
                "single-mode fiber": "has minimal light reflection as the signal travels down the core",
                "single-mode fiber.": "transmits signals using pulses of light"
            }
        }
    },
    "229": {
        "old_title": "Drag and drop the traffic types from the left onto the QoS delivery mechanisms on the right.",
        "title": "Drag and drop the traffic types from the left onto the QoS delivery mechanisms on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "database synchronization traffic",
                "standard Web browsing traffic",
                "video traffic",
                "VoIP traffic"
            ],
            "targets": [
                "best effort",
                "policing",
                "priority queue",
                "shaping"
            ],
            "correctMatches": {
                "shaping": "database synchronization traffic",
                "policing": "video traffic",
                "best effort": "standard Web browsing traffic",
                "priority queue": "VoIP traffic"
            }
        }
    },
    "230": {
        "old_title": "Drag and drop the statements about AAA services from the left to the corresponding AAA services on the right. Not all options are used.",
        "title": "Drag and drop the statements about AAA services from the left to the corresponding AAA services on the right. Not all options are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "It grants access to network assets, such as FTP servers.",
                "It restricts the CLI commands that a user is able to perform.",
                "It performs user validation via TACACS+.",
                "It records the duration of each connection.",
                "It supports User Access Reporting."
            ],
            "targets": [
                "Accounting",
                "Accounting.",
                "Authorization",
                "Authorization."
            ],
            "correctMatches": {
                "Accounting": "It supports User Access Reporting.",
                "Accounting.": "It records the duration of each connection.",
                "Authorization": "It restricts the CLI commands that a user is able to perform.",
                "Authorization.": "It grants access to network assets, such as FTP servers."
            }
        }
    },
    "231": {
        "old_title": "An engineer needs to configure a switch with port security to ensure devices are unable to flood the port. The port must be configured to permit only two dynamic sticky MAC addresses. Drag and drop the configuration commands into the correct sequence on the right. Not all commands are used.",
        "title": "An engineer needs to configure a switch with port security to ensure devices are unable to flood the port. The port must be configured to permit only two random MAC addresses at a time. Drag and drop the required configuration commands from the left onto the sequence on the right. Not all commands are used. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "switchport mode access",
                "switchport port-security",
                "switchport port-security mac-address sticky",
                "switchport port-security maximum 2",
                "switchport port-security violation shutdown"
            ],
            "targets": [
                "1",
                "2",
                "3",
                "4"
            ],
            "correctMatches": {
                "1": "switchport mode access",
                "2": "switchport port-security",
                "3": "switchport port-security mac-address sticky",
                "4": "switchport port-security maximum 2"
            }
        }
    },
    "223": {
        "old_title": "Drag and drop the descriptions of security features from the left onto the corresponding features on the right.",
        "title": "Drag and drop the descriptions of security features from the left onto the corresponding features on the right. (Drag and Drop Question)",
        "answer_data": null
    },
    "247": {
        "old_title": "Drag and drop the characteristics from the left onto the corresponding cable types on the right.",
        "title": "Drag and drop the characteristic from the left onto the cable type on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "supplies conduit for PoE implementations",
                "used for high-throughput over short distances",
                "transmits signals using pulses of light",
                "transmits data in the form of electronic signals"
            ],
            "targets": [
                "Copper 1",
                "Copper 2",
                "Multi-mode fiber 1",
                "Multi-mode fiber 2"
            ],
            "correctMatches": {
                "Copper 1": "transmits data in the form of electronic signals",
                "Copper 2": "supplies conduit for PoE implementations",
                "Multi-mode fiber 1": "used for high-throughput over short distances",
                "Multi-mode fiber 2": "transmits signals using pulses of light"
            }
        }
    },
    "248": {
        "old_title": "Drag and drop the characteristics from the left onto the corresponding cable types on the right.",
        "title": "Drag and drop the characteristic from the left onto the cable type on the right. (Drag and Drop Question)",
        "answer_data": {
            "items": [
                "contains a conductor, bedding, and sheathing",
                "has minimal light reflection as the signal travels down the core",
                "comprised of shielded or unshielded twisted pairs",
                "transmits signals using pulses of light"
            ],
            "targets": [
                "copper",
                "copper.",
                "single-mode fiber",
                "single-mode fiber."
            ],
            "correctMatches": {
                "copper": "contains a conductor, bedding, and sheathing",
                "copper.": "comprised of shielded or unshielded twisted pairs",
                "single-mode fiber": "has minimal light reflection as the signal travels down the core",
                "single-mode fiber.": "transmits signals using pulses of light"
            }
        }
    }
}
JSON;
    }
};
