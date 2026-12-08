<?php

return [
    'api_token' => env('AGENT_API_TOKEN'),

    'default_carrier_id' => (int) env('WHATSAPP_DEFAULT_CARRIER_ID', 1),

    'duplicate_days' => 2,

    'cloud' => [
        'verify_token' => env('WHATSAPP_CLOUD_VERIFY_TOKEN'),
        'app_secret' => env('WHATSAPP_CLOUD_APP_SECRET'),
        'access_token' => env('WHATSAPP_CLOUD_ACCESS_TOKEN'),
        'phone_number_id' => env('WHATSAPP_CLOUD_PHONE_NUMBER_ID'),
        'waba_id' => env('WHATSAPP_CLOUD_WABA_ID'),
    ],

    'sellers' => [
        'marve' => 1,
        'fatima' => 2,
        'fátima' => 2,
        'samantha' => 3,
        'osvaldo' => 9,
        'm' => 1,
        'f' => 2,
        's' => 3,
        'o' => 9,
    ],

    'restock_on_sale' => [
        'KIT-PRO-N',
        'KIT-PRO-R',
        'KIT-PRO-A',
        'MN-R-ROJA',
        'MN-R-AZUL',
        'ASTRO-PEQUE',
        'PORT-PRO-R-GRIS',
    ],

    /*
     | Alias de producto/combo. El primero que coincida gana: más específico arriba.
     | type: product | combo
     | pair: si el texto habla de par/pares, 1 par = 2 unidades (intercoms).
     */
    'aliases' => [
        ['pattern' => '/combo\s*racing\s*negro|com[\-\s]?km[\-\s]?n\b/iu', 'code' => 'COM-KM-N', 'type' => 'combo'],
        ['pattern' => '/combo\s*racing\s*azul|com[\-\s]?km[\-\s]?a\b/iu', 'code' => 'COM-KM-A', 'type' => 'combo'],
        ['pattern' => '/combo\s*racing\s*rojo|com[\-\s]?km[\-\s]?r\b/iu', 'code' => 'COM-KM-R', 'type' => 'combo'],
        ['pattern' => '/combo\s*(kit)?.{0,12}diamante.{0,12}negro|comb[\-\s]?kit[\-\s]?espe[\-\s]?n\b/iu', 'code' => 'COMB-KIT-ESPE-N', 'type' => 'combo'],
        ['pattern' => '/combo\s*(kit)?.{0,12}diamante.{0,12}rojo|comb[\-\s]?kit[\-\s]?espe[\-\s]?r\b/iu', 'code' => 'COMB-KIT-ESPE-R', 'type' => 'combo'],
        ['pattern' => '/combo\s*(kit)?.{0,12}diamante.{0,12}azul|comb[\-\s]?kit[\-\s]?espe[\-\s]?a\b/iu', 'code' => 'COMB-KIT-ESPE-A', 'type' => 'combo'],

        ['pattern' => '/kit\s*(protaper|pro\s*taper)?.{0,8}negro|kit[\-\s]?pro[\-\s]?n\b/iu', 'code' => 'KIT-PRO-N', 'type' => 'product'],
        ['pattern' => '/kit\s*(protaper|pro\s*taper)?.{0,8}rojo|kit[\-\s]?pro[\-\s]?r\b/iu', 'code' => 'KIT-PRO-R', 'type' => 'product'],
        ['pattern' => '/kit\s*(protaper|pro\s*taper)?.{0,8}azul|kit[\-\s]?pro[\-\s]?a\b/iu', 'code' => 'KIT-PRO-A', 'type' => 'product'],

        ['pattern' => '/(diamante|aler[oó]n).{0,24}fibra|fibra.{0,16}(carbono|diamante)|espe[\-\s]?df\b/iu', 'code' => 'ESPE-DF', 'type' => 'product'],
        ['pattern' => '/diamante.{0,12}(rojo|roja)|espe[\-\s]?dr\b/iu', 'code' => 'ESPE-DR', 'type' => 'product'],
        ['pattern' => '/diamante.{0,12}azul|espe[\-\s]?da\b/iu', 'code' => 'ESPE-DA', 'type' => 'product'],
        ['pattern' => '/diamante|diamnat|tipo\s*hoja|espe[\-\s]?dn\b/iu', 'code' => 'ESPE-DN', 'type' => 'product'],

        ['pattern' => '/aler[oó]n.{0,20}led|espe[\-\s]?aleron[\-\s]?led/iu', 'code' => 'ESPE-ALERON-LED-N', 'type' => 'product'],
        ['pattern' => '/diamante.{0,16}tornasol|tornasol.{0,16}diamante|espe[\-\s]?dt\b/iu', 'code' => 'ESPE-DT', 'type' => 'product'],
        ['pattern' => '/aler[oó]n.{0,16}tornasol|tornasol.{0,16}aler[oó]n|espe[\-\s]?aleron[\-\s]?t[\-\s]?s/iu', 'code' => 'ESPE-ALERON-T-S', 'type' => 'product'],
        ['pattern' => '/aler[oó]n/iu', 'code' => 'ESPE-ALERON-NL-S', 'type' => 'product'],

        ['pattern' => '/porta.{0,16}apache.{0,12}(gris|gray)|port[\-\s]?apa[\-\s]?g\b/iu', 'code' => 'PORT-APA-G', 'type' => 'product'],
        ['pattern' => '/porta.{0,16}apache|port[\-\s]?apa[\-\s]?r\b/iu', 'code' => 'PORT-APA-R', 'type' => 'product'],
        ['pattern' => '/porta.{0,16}ns.{0,12}roja|port[\-\s]?ns[\-\s]?r\b/iu', 'code' => 'PORT-NS-R', 'type' => 'product'],
        ['pattern' => '/porta.{0,16}ns|port[\-\s]?ns[\-\s]?g\b/iu', 'code' => 'PORT-NS-G', 'type' => 'product'],
        ['pattern' => '/porta.{0,16}pro.{0,12}gris|port[\-\s]?pro[\-\s]?r[\-\s]?gris/iu', 'code' => 'PORT-PRO-R-GRIS', 'type' => 'product'],
        ['pattern' => '/porta.{0,16}pro|port[\-\s]?pro[\-\s]?r\b/iu', 'code' => 'PORT-PRO-R', 'type' => 'product'],
        ['pattern' => '/antivibraci[oó]n.{0,24}cargador|porta.{0,28}cargador|porta[\-\s]?tel[\-\s]?av3/iu', 'code' => 'PORTA-TEL-AV3', 'type' => 'product'],
        ['pattern' => '/antivibraci[oó]n.{0,12}full|porta[\-\s]?tel[\-\s]?av2/iu', 'code' => 'PORTA-TEL-AV2', 'type' => 'product'],
        ['pattern' => '/porta\s*(tel[eé]fono|cel)|antivibraci[oó]n|porta[\-\s]?tel[\-\s]?av/iu', 'code' => 'PORTA-TEL-AV', 'type' => 'product'],

        ['pattern' => '/acelerador.{0,28}azul|acele[\-\s]?ra[\-\s]?acerbis[\-\s]?a/iu', 'code' => 'ACELE-RA-ACERBIS-A', 'type' => 'product'],
        ['pattern' => '/acelerador.{0,28}roja|acele[\-\s]?ra[\-\s]?acerbis[\-\s]?r/iu', 'code' => 'ACELE-RA-ACERBIS-R', 'type' => 'product'],
        ['pattern' => '/acelerador.{0,28}negra|acele[\-\s]?ra[\-\s]?acerbis[\-\s]?n/iu', 'code' => 'ACELE-RA-ACERBIS-N', 'type' => 'product'],

        ['pattern' => '/acerbis.{0,8}roja|protector.{0,16}roja|acer[\-\s]?r\b/iu', 'code' => 'ACER-R', 'type' => 'product'],
        ['pattern' => '/acerbis.{0,8}azul|protector.{0,16}azul|acer[\-\s]?a\b/iu', 'code' => 'ACER-A', 'type' => 'product'],
        ['pattern' => '/acerbis|protector\s*manecilla|acer[\-\s]?n\b/iu', 'code' => 'ACER-N', 'type' => 'product'],

        ['pattern' => '/manecillas?.{0,24}(roja|rojo).{0,16}transparente|transparente.{0,16}(roja|rojo)|mn[\-\s]?rv2[\-\s]?roja/iu', 'code' => 'MN-RV2-ROJA', 'type' => 'product'],
        ['pattern' => '/manecillas?.{0,24}azul.{0,16}transparente|transparente.{0,16}azul|mn[\-\s]?rv2[\-\s]?azul/iu', 'code' => 'MN-RV2-AZUL', 'type' => 'product'],
        ['pattern' => '/manecillas?.{0,24}negra.{0,16}transparente|transparente.{0,16}negra|mn[\-\s]?rv2[\-\s]?negra/iu', 'code' => 'MN-RV2-NEGRA', 'type' => 'product'],
        ['pattern' => '/manecillas?.{0,12}roja|mn[\-\s]?r[\-\s]?roja/iu', 'code' => 'MN-R-ROJA', 'type' => 'product'],
        ['pattern' => '/manecillas?.{0,12}azul|mn[\-\s]?r[\-\s]?azul/iu', 'code' => 'MN-R-AZUL', 'type' => 'product'],
        ['pattern' => '/manecillas?.{0,12}negra|mn[\-\s]?r[\-\s]?negra/iu', 'code' => 'MN-R-NEGRA', 'type' => 'product'],

        ['pattern' => '/manguillos?.{0,20}protaper|pu[nñ]os?.{0,16}protaper|man[\-\s]?pro[\-\s]?var/iu', 'code' => 'MAN-PRO-VAR', 'type' => 'product'],
        ['pattern' => '/slider/iu', 'code' => 'SLD-VAR-01', 'type' => 'product'],

        ['pattern' => '/inter(com|comunicador)?|y13/iu', 'code' => 'INTER-Y13-PRO', 'type' => 'product', 'pair' => true],
        ['pattern' => '/t3000|combo.{0,16}t3000|reloj.{0,12}t3000/iu', 'code' => 'T3000-ULTRA', 'type' => 'product'],
        ['pattern' => '/reloj.{0,24}inteligente|smart.?watch|reloj[\-\s]?int[\-\s]?7/iu', 'code' => 'RELOJ-INT-7B', 'type' => 'product'],

        ['pattern' => '/bater[ií]a.{0,20}(gel.{0,12})?senli.{0,12}6[\.,]?5|senli.{0,12}(gel.{0,8})?6[\.,]?5|senli[\-\s]?gel[\-\s]?65/iu', 'code' => 'SENLI-GEL-65AH', 'type' => 'product'],
        ['pattern' => '/l[aá]mpara.{0,16}solar|lamp[\-\s]?tday/iu', 'code' => 'LAMP-TDAY-1200', 'type' => 'product'],
        ['pattern' => '/(luces?|gu[ií]a).{0,24}(20\s*m|40\s*m|amarill)|guia[\-\s]?002/iu', 'code' => 'GUIA-002', 'type' => 'product'],
        ['pattern' => '/(luces?|gu[ií]a).{0,24}(50\s*m|multicolor)|guia[\-\s]?001/iu', 'code' => 'GUIA-001', 'type' => 'product'],
        ['pattern' => '/foco.{0,24}ventilador|ventilador.{0,16}(led|foco)|foc[\-\s]?00?3|foc[\-\s]?vent/iu', 'code' => 'FOC-003', 'type' => 'product'],
        ['pattern' => '/ventilador.{0,24}humidificad|humidificad.{0,24}ventilador|mini.?ventilador.{0,20}humid|vent[\-\s]?hum/iu', 'code' => 'VENT-HUM-001', 'type' => 'product'],
        ['pattern' => '/hal[oó]genas?|halo[\-\s]?switch/iu', 'code' => 'HALO-SWITCH-01', 'type' => 'product'],
        ['pattern' => '/capa.{0,24}kmc|kmc.{0,16}capa|capl[\-\s]?002/iu', 'code' => 'CAPL-002', 'type' => 'product'],
        ['pattern' => '/capa.{0,16}lluvia|capl[\-\s]?001/iu', 'code' => 'CAPL-001', 'type' => 'product'],
        ['pattern' => '/espejo\s*universal|espe[\-\s]?uni\b/iu', 'code' => 'ESPE-UNI', 'type' => 'product'],

        ['pattern' => '/santa.{0,24}flow|santa.{0,20}baila|nalgut/iu', 'code' => 'SANTA-FLOW', 'type' => 'product'],
        ['pattern' => '/astronauta.{0,12}(peque|chico|mini)|astro[\-\s]?peque/iu', 'code' => 'ASTRO-PEQUE', 'type' => 'product'],
        ['pattern' => '/conejo|astro[\-\s]?cj/iu', 'code' => 'ASTRO-CJ', 'type' => 'product'],
        ['pattern' => '/astronauta|astro[\-\s]?bg/iu', 'code' => 'ASTRO-BG', 'type' => 'product'],

        ['pattern' => '/(bocina|proyector|proyecto|bolda).{0,12}(galax|galaxi)|proyect?or?\s*galax|proyect?[\-\s]?galaxia/iu', 'code' => 'PROYEC-GALAXIA', 'type' => 'product'],
        ['pattern' => '/(bocina|proyector|proyecto|bolda).{0,12}disco|proyect?[\-\s]?disco/iu', 'code' => 'PROYEC-DISCO', 'type' => 'product'],
        ['pattern' => '/galax[yi]a?/iu', 'code' => 'PROYEC-GALAXIA', 'type' => 'product'],
        ['pattern' => '/disco/iu', 'code' => 'PROYEC-DISCO', 'type' => 'product'],

        ['pattern' => '/rompevientos?.{0,16}tornasol|rompe[\-\s]?ra[\-\s]?t\b/iu', 'code' => 'ROMPE-RA-T', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,20}fibra|rompe[\-\s]?ra[\-\s]?f\b/iu', 'code' => 'ROMPE-RA-F', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,16}(ahumado|transparente)|rompe[\-\s]?ra[\-\s]?tr\b/iu', 'code' => 'ROMPE-RA-TR', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,16}azul|rompe[\-\s]?ra[\-\s]?az/iu', 'code' => 'ROMPE-RA-AZ', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,16}racing.{0,8}negro|rompe[\-\s]?ra[\-\s]?n\b/iu', 'code' => 'ROMPE-RA-N', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,16}ns.{0,12}roja|rompe[\-\s]?ns[\-\s]?r\b/iu', 'code' => 'ROMPE-NS-R', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,16}ns.{0,12}(blanco|blanca)|rompe[\-\s]?ns[\-\s]?br/iu', 'code' => 'ROMPE-NS-BR', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,16}ns.{0,12}gris|rompe[\-\s]?ns[\-\s]?ng/iu', 'code' => 'ROMPE-NS-NG', 'type' => 'product'],
        ['pattern' => '/rompevientos?.{0,12}led|rompe[\-\s]?led/iu', 'code' => 'ROMPE-LED-VARIOS', 'type' => 'product'],

        ['pattern' => '/ba[uú]l/iu', 'code' => 'BAUL-45-3', 'type' => 'product'],
        ['pattern' => '/evo.{0,16}(protaper|negro)|tim[\-\s]?evo[\-\s]?n\b/iu', 'code' => 'TIM-EVO-N', 'type' => 'product'],
        ['pattern' => '/tim[oó]n.{0,12}(plata|plateado)|tim[\-\s]?pro[\-\s]?plata/iu', 'code' => 'TIM-PRO-PLATA', 'type' => 'product'],
        ['pattern' => '/tim[oó]n.{0,12}(oro|dorado)|tim[\-\s]?pro[\-\s]?gold/iu', 'code' => 'TIM-PRO-GOLD', 'type' => 'product'],
        ['pattern' => '/direccional|dir[\-\s]?x[\-\s]?sm/iu', 'code' => 'DIR-X-SM', 'type' => 'product'],
    ],

    'geo_aliases' => [
        'chalatenango sur' => ['Chalatenango', 'Chalatenango'],
        'sonsonate centro' => ['Sonsonate', 'Sonsonate'],
        'puerto de la libertad' => ['La Libertad', 'La Libertad'],
        'tipoca' => ['La Unión', 'Intipucá'],
        'tipocá' => ['La Unión', 'Intipucá'],
        'caduco' => ['Sonsonate', 'Caluco'],
        'la union norte' => ['La Unión', 'Pasaquina'],
        'pasaquina' => ['La Unión', 'Pasaquina'],
        'ateos' => ['La Libertad', 'Sacacoyo'],
        'sacacoyo' => ['La Libertad', 'Sacacoyo'],
        'san miguel centro' => ['San Miguel', 'San Miguel'],
        'san salvador este' => ['San Salvador', 'Soyapango'],
        'el encuentro' => ['San Salvador', 'Soyapango'],
        'santo tomas' => ['San Salvador', 'Santo Tomás'],
        'santo tomás' => ['San Salvador', 'Santo Tomás'],
        'tejutepeque' => ['Cabañas', 'Tejutepeque'],
        'cerro colorado' => ['Cabañas', 'Tejutepeque'],
        'metalio' => ['Sonsonate', 'Acajutla'],
        'hachadura' => ['Sonsonate', 'Acajutla'],
        'el delirio' => ['San Miguel', 'San Miguel'],
        'sensunte peque' => ['Cabañas', 'Sensuntepeque'],
        'sensuntepeque' => ['Cabañas', 'Sensuntepeque'],
        'ilobasco' => ['Cabañas', 'Ilobasco'],
        'usulutan centro' => ['Usulután', 'Usulután'],
        'san juan opico' => ['La Libertad', 'San Juan Opico'],
        'san jose las flores' => ['Chalatenango', 'San José Las Flores / Las Flores'],
        'las flores' => ['Chalatenango', 'San José Las Flores / Las Flores'],
    ],
];
