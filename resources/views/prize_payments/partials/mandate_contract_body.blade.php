<div class="mandate-doc">
    <div class="mandate-header">
        <div class="mandate-title">ACUERDO ESPECÍFICO DE MANDATO DE PAGO DE PREMIOS</div>
        <div class="mandate-subtitle">ENTRE PARTILOT, S.L.U. Y LA ENTIDAD</div>
        <div class="mandate-tag">Un acuerdo independiente por cada sorteo con premios</div>
    </div>

    <h3 class="mandate-section-title">Ficha del acuerdo</h3>
    <table class="mandate-table">
        <tr>
            <th>Referencia del acuerdo</th>
            <td><strong>{{ $contractData['agreement_reference'] }}</strong></td>
        </tr>
        <tr>
            <th>Sorteo de referencia</th>
            <td>{{ $contractData['lottery_name'] }} — {{ $contractData['draw_date'] }}</td>
        </tr>
        <tr>
            <th>Entidad</th>
            <td>{{ $contractData['entity_name'] }} — CIF/NIF {{ $contractData['entity_nif'] }}</td>
        </tr>
        <tr>
            <th>Contrato Marco previo</th>
            <td>Suscrito el {{ $contractData['framework_signed_date'] }} — Ref. {{ $contractData['framework_reference'] }}</td>
        </tr>
        <tr>
            <th>Importe total a gestionar</th>
            <td><strong>{{ $contractData['total_amount_formatted'] }}</strong></td>
        </tr>
        <tr>
            <th>Cuenta bancaria de destino</th>
            <td style="font-family: monospace;">{{ $contractData['partilot_iban'] }}</td>
        </tr>
        <tr>
            <th>Plazo de ingreso</th>
            <td>{{ $contractData['deposit_deadline_label'] }}</td>
        </tr>
        <tr>
            <th>Plazo legal de cobro</th>
            <td>3 meses desde la fecha del sorteo (caduca el {{ $contractData['legal_expiry_date'] }})</td>
        </tr>
        <tr>
            <th>Firmante</th>
            <td>{{ $contractData['signer_display'] }}</td>
        </tr>
        <tr>
            <th>Tipo de firma</th>
            <td>Electrónica avanzada con registro de identidad, IP, sello temporal y hash SHA-256</td>
        </tr>
        <tr>
            <th>Versión</th>
            <td>2.0</td>
        </tr>
    </table>

    <div class="mandate-notice">
        Este acuerdo autoriza a PARTILOT a gestionar en nombre de la Entidad el pago de premios de un sorteo concreto. Una vez firmado e ingresados los fondos, el proceso no puede detenerse ni revertirse mientras haya pagos pendientes. El firmante debe verificar el importe y los datos del sorteo antes de firmar. Este acuerdo es independiente del Contrato Marco pero requiere que este ya esté suscrito y vigente.
    </div>

    <h3 class="mandate-section-title">REUNIDOS</h3>
    <p>
        De una parte, <strong>{{ $contractData['partilot_legal_name'] }}</strong> (en adelante, «PARTILOT» o «el Mandatario»), con NIF <strong>{{ $contractData['partilot_nif'] }}</strong>, domiciliada en {{ $contractData['partilot_address'] }}, representada en este acto por {{ $contractData['partilot_representative'] }}.
    </p>
    <p>
        De otra parte, la Entidad denominada <strong>{{ $contractData['entity_name'] }}</strong>, con CIF/NIF <strong>{{ $contractData['entity_nif'] }}</strong>, domiciliada en {{ $contractData['entity_address'] }}, representada por D./Dña. <strong>{{ $contractData['signer_name'] }}</strong>, con DNI/NIE <strong>{{ $contractData['signer_nif'] }}</strong>, quien actúa en nombre y por cuenta de la Entidad en calidad de <strong>{{ $contractData['signer_role'] }}</strong> al amparo de la declaración de poderes recogida en el Contrato Marco suscrito con fecha {{ $contractData['framework_signed_date'] }} (Ref. {{ $contractData['framework_reference'] }}) (en adelante, «la Entidad» o «el Mandante»).
    </p>
    <p>
        Ambas partes reconocen la validez y vigencia del Contrato Marco de Uso de la Plataforma, que sirve de base a este acuerdo, y acuerdan suscribir el presente Acuerdo Específico de Mandato de Pago de Premios con arreglo a las siguientes
    </p>

    <h3 class="mandate-section-title">ESTIPULACIONES</h3>

    <h4>Estipulación Primera — Objeto del mandato</h4>
    <p>
        La Entidad, en su condición de Mandante, otorga a PARTILOT, en su condición de Mandatario, un mandato específico, expreso y documentado para que, actuando en nombre y por cuenta de la Entidad y con los fondos que esta le provea, ejecute el pago de los premios correspondientes a las participaciones de lotería premiadas del sorteo identificado en la ficha de este acuerdo.
    </p>
    <p>
        El origen de los fondos objeto de este mandato es el siguiente: la Entidad ha adquirido décimos de lotería y ha emitido participaciones entre sus socios o colaboradores. Una vez celebrado el sorteo, la Entidad ha presentado los décimos premiados ante el Punto de Venta Autorizado correspondiente y ha cobrado el importe del premio, como haría cualquier titular de un décimo premiado. Los fondos ingresados en la cuenta bancaria de PARTILOT son, por tanto, el premio de lotería ya cobrado por la Entidad, que encarga a PARTILOT su distribución entre los participantes con derecho a cobro.
    </p>
    <p>
        El presente mandato tiene carácter puntual y se refiere exclusivamente al sorteo y al importe indicados en la ficha de este acuerdo. No ampara ningún otro sorteo ni importe distinto de los aquí recogidos.
    </p>

    <h4>Estipulación Segunda — Datos del sorteo y del encargo</h4>
    <table class="mandate-table">
        <tr>
            <th>Sorteo</th>
            <td>{{ $contractData['lottery_name'] }}</td>
        </tr>
        <tr>
            <th>Fecha del sorteo</th>
            <td>{{ $contractData['draw_date'] }}</td>
        </tr>
        <tr>
            <th>Número(s) premiado(s)</th>
            <td>{{ $contractData['winning_numbers_label'] }}</td>
        </tr>
        <tr>
            <th>Nº de participaciones premiadas</th>
            <td>{{ $contractData['winning_participations_count'] }}</td>
        </tr>
        <tr>
            <th>Premio por participación</th>
            <td>{{ $contractData['prize_per_participation_label'] }}</td>
        </tr>
        <tr>
            <th>Importe total del mandato</th>
            <td><strong>{{ $contractData['total_amount_formatted'] }}</strong> (suma de todos los premios a gestionar por PARTILOT)</td>
        </tr>
        <tr>
            <th>Fecha límite de ingreso</th>
            <td>{{ $contractData['deposit_deadline_label'] }}</td>
        </tr>
        <tr>
            <th>Plazo legal de cobro del usuario</th>
            <td>3 meses desde la fecha del sorteo — caduca el {{ $contractData['legal_expiry_date'] }}</td>
        </tr>
    </table>

    <h4>Estipulación Tercera — Modalidad de pago y régimen específico de las participaciones digitales</h4>
    <p>
        Antes de la celebración del sorteo, y en cualquier caso antes de que se produzca el primer resultado premiado, la Entidad debe elegir la modalidad de pago de premios aplicable a este sorteo, entre las dos siguientes:
    </p>
    <ul>
        <li><strong>Modalidad A — Pago a través de la Plataforma:</strong> la Entidad ingresa el importe total de los premios en la cuenta bancaria de PARTILOT, y PARTILOT ejecuta automáticamente el pago a cada participante premiado según su elección (transferencia bancaria, donación o código de recarga).</li>
        <li><strong>Modalidad B — Pago presencial por la Entidad:</strong> la Entidad gestiona directamente el pago a los participantes premiados a través del panel de gestión de la Plataforma, verificando y registrando cada pago de forma individual.</li>
    </ul>
    <p>
        La elección de la modalidad de pago se realiza una única vez por sorteo, antes de su celebración, y es exclusiva para dicho sorteo: no es posible utilizar la Modalidad A para unas participaciones y la Modalidad B para otras del mismo sorteo. Si la Entidad no ha realizado la elección antes del sorteo, el sistema la solicitará de forma obligatoria antes de habilitar cualquier opción de cobro.
    </p>
    <p><strong>Modalidad elegida para este sorteo:</strong> {{ $contractData['modality_label'] }}.</p>
    <p><strong>Régimen específico de las participaciones digitales en la Modalidad B:</strong></p>
    <p>
        Las participaciones digitales son aquellas que los Usuarios Finales tienen vinculadas a su cuenta en la Plataforma. A diferencia de las participaciones físicas, el usuario no dispone de ningún soporte en papel que pueda presentar presencialmente ante la Entidad para cobrar. Por tanto, aunque la Entidad haya elegido la Modalidad B, las participaciones digitales premiadas solo pueden ser cobradas por sus titulares a través de la Plataforma.
    </p>
    <p>
        Para que los titulares de participaciones digitales premiadas puedan cobrar, la Entidad está obligada a ingresar en la Plataforma el importe correspondiente a dichas participaciones. El sistema calcula automáticamente este importe en el momento del escrutinio. Hasta que la Entidad realice dicho ingreso, las participaciones digitales premiadas permanecen en estado pendiente, siendo notificados sus titulares de dicha circunstancia. En cuanto PARTILOT valida el ingreso, las participaciones se desbloquean y el usuario puede cobrar. Las participaciones físicas del mismo sorteo las sigue gestionando la Entidad de forma presencial.
    </p>
    <p>
        Si la Entidad no ingresa el importe correspondiente a las participaciones digitales premiadas antes del vencimiento del plazo legal de cobro de tres (3) meses desde el sorteo, dichas participaciones caducarán automáticamente. PARTILOT notificará a los usuarios afectados que deben dirigir cualquier reclamación directamente a la Entidad, no asumiendo PARTILOT responsabilidad económica alguna en este supuesto.
    </p>

    <h4>Estipulación Cuarta — Titularidad de los fondos y cuenta bancaria de PARTILOT</h4>
    <p><strong>4.1</strong> Los fondos que la Entidad ingresará en cumplimiento del presente acuerdo son, en todo momento y a todos los efectos, de titularidad exclusiva de la Entidad. Su ingreso en la cuenta bancaria de PARTILOT no implica transmisión de propiedad ni incorporación de dichos fondos al patrimonio de PARTILOT.</p>
    <p><strong>4.2</strong> La Entidad ingresará el importe total del mandato en la cuenta bancaria específicamente designada a tal efecto, separada de las cuentas operativas de PARTILOT, conforme a los datos que se indican en la ficha del presente acuerdo (IBAN: <strong>{{ $contractData['partilot_iban'] }}</strong>, concepto obligatorio: <strong>{{ $contractData['deposit_concept'] }}</strong>). El ingreso debe realizarse exactamente por el importe indicado y con el concepto especificado. Si el importe o el concepto no coinciden, PARTILOT no podrá validar el ingreso y los pagos no se activarán, sin que PARTILOT asuma responsabilidad por los retrasos derivados de ingresos incorrectos o incompletos.</p>
    <p><strong>4.3</strong> PARTILOT queda expresamente prohibida de: utilizar los fondos en custodia para cualquier fin distinto al pago de los premios identificados en el presente acuerdo; compensar dichos fondos con deudas de la Entidad frente a PARTILOT por otros conceptos; pignorar, ceder o gravar los fondos en custodia a favor de terceros; y retener los fondos más allá de los plazos establecidos en el presente acuerdo.</p>
    <p>
        En caso de concurso de acreedores, insolvencia o cualquier procedimiento judicial sobre el patrimonio de PARTILOT, los fondos mantenidos en la cuenta bancaria destinada a este mandato no formarán parte de la masa activa del concurso, debiendo ser restituidos íntegramente a la Entidad. La separación contable y bancaria de estos fondos es la garantía de esta protección.
    </p>

    <h4>Estipulación Quinta — Proceso de activación y validación del ingreso</h4>
    <p><strong>5.1</strong> Una vez firmado el presente acuerdo, la Entidad dispondrá del plazo indicado en la Estipulación Segunda para realizar el ingreso en la cuenta bancaria.</p>
    <p><strong>5.2</strong> PARTILOT verificará la recepción del ingreso y su coincidencia con el importe acordado. Hasta que la validación no sea confirmada por PARTILOT, no se habilitarán las opciones de cobro para los Usuarios Finales en la Plataforma.</p>
    <p><strong>5.3</strong> Si transcurrido el plazo de ingreso la Entidad no hubiera realizado la transferencia, PARTILOT lo notificará a la Entidad, siendo esta la única responsable frente a los Usuarios Finales titulares de participaciones premiadas por la demora o imposibilidad de cobro derivada del incumplimiento de esta obligación.</p>
    <p><strong>5.4</strong> PARTILOT notificará a la Entidad la confirmación de la recepción y validación del ingreso, así como la activación de las opciones de cobro para los Usuarios Finales.</p>

    <h4>Estipulación Sexta — Ejecución de los pagos a los Usuarios Finales</h4>
    <p><strong>6.1</strong> Una vez validado el ingreso, los Usuarios Finales titulares de participaciones premiadas podrán solicitar el cobro de su premio a través de la Plataforma en cualquiera de las modalidades habilitadas: transferencia bancaria, donación a la Entidad o generación de código de recarga. Cada modalidad es irrevocable una vez confirmada por el Usuario.</p>
    <p><strong>6.2</strong> Las transferencias bancarias se tramitarán mediante remesa bancaria agrupada, en el plazo habitual de la entidad bancaria de PARTILOT. PARTILOT no garantiza plazos de ingreso específicos en la cuenta del beneficiario, al depender del sistema bancario.</p>
    <p><strong>6.3</strong> PARTILOT ejecutará las transferencias sobre los datos bancarios facilitados por los Usuarios Finales. Si una transferencia es rechazada por datos incorrectos, la participación retornará al estado pendiente de cobro para que el usuario pueda reiniciar el proceso, sin responsabilidad de PARTILOT por dicho rechazo.</p>
    <p><strong>6.4 Régimen fiscal de los premios gestionados — exención de retención.</strong> PARTILOT gestiona exclusivamente premios menores de lotería, es decir, premios que por su naturaleza y cuantía individual no superan el umbral a partir del cual la normativa fiscal española establece la obligación de retención de IRPF. Los premios cuyo importe por décimo completo supera dicho umbral deben ser cobrados directamente por la Entidad en el Punto de Venta Autorizado y no son objeto de gestión a través de la Plataforma. Si por alguna circunstancia excepcional un premio gestionado en la Plataforma superara el umbral legal, la Entidad es la única responsable de gestionar dicha situación conforme a la normativa fiscal aplicable.</p>

    <h4>Estipulación Séptima — Plazo legal de cobro y caducidad</h4>
    <p><strong>7.1</strong> Conforme a la normativa de Loterías y Apuestas del Estado, el derecho al cobro de premios caduca a los tres (3) meses desde la fecha oficial del sorteo. Transcurrido este plazo, ninguna participación premiada podrá ser objeto de reclamación.</p>
    <p><strong>7.2</strong> Durante el período de cobro, si un Usuario Final no solicita el cobro de su premio, la participación permanecerá en estado pendiente. PARTILOT podrá enviar notificaciones recordatorias, sin que ello implique responsabilidad adicional si el usuario no responde.</p>
    <p><strong>7.3</strong> Una vez vencido el plazo legal de cobro, PARTILOT calculará el importe sobrante, que comprenderá: los importes de participaciones premiadas no reclamadas dentro del plazo legal; los importes de transferencias rechazadas definitivamente y no subsanadas; y los importes de diferencias por redondeo derivadas del proceso de cálculo y distribución de premios.</p>

    <h4>Estipulación Octava — Devolución del sobrante y cierre del mandato</h4>
    <p><strong>8.1</strong> En el plazo máximo de treinta (30) días naturales desde el vencimiento del plazo legal de cobro, PARTILOT realizará una transferencia bancaria a la cuenta de la Entidad por el importe sobrante total:</p>
    <table class="mandate-table">
        <tr>
            <th>Cuenta de devolución del sobrante</th>
            <td style="font-family: monospace;">{{ $contractData['entity_iban'] }}</td>
        </tr>
        <tr>
            <th>Titular</th>
            <td>{{ $contractData['entity_name'] }}</td>
        </tr>
        <tr>
            <th>Concepto de la devolución</th>
            <td style="font-family: monospace;">SOBRANTE {{ $contractData['agreement_reference'] }} — {{ $contractData['lottery_name'] }}</td>
        </tr>
        <tr>
            <th>Plazo máximo</th>
            <td>30 días naturales desde el vencimiento del plazo de cobro</td>
        </tr>
    </table>
    <p><strong>8.2 Acceso a los datos de liquidación.</strong> La Entidad tiene acceso en todo momento a los datos completos del sorteo a través de su panel de gestión en la Plataforma, sin que PARTILOT emita un informe de liquidación independiente en soporte separado. Los datos accesibles en el panel incluyen: importe total ingresado por la Entidad; número de participaciones premiadas y total de premios a distribuir; detalle de pagos ejecutados; importe de rechazos bancarios y su resolución; importe sobrante devuelto a la Entidad; fecha y referencia de la transferencia de devolución; y saldo final del mandato.</p>
    <p><strong>8.3 Cierre del mandato.</strong> El presente mandato queda formalmente cerrado en el momento en que se ejecuta la transferencia de devolución del sobrante conforme al apartado 8.1 y el saldo de la cuenta destinada a este mandato queda en cero. La Entidad puede verificar en todo momento, desde su panel, que dicho saldo es cero. A partir del cierre, PARTILOT no tiene obligación alguna de gestionar reclamaciones sobre el sorteo objeto de este acuerdo, siendo la Entidad la única responsable de cualquier reclamación posterior. Si el saldo no resultara cero tras la devolución del sobrante, PARTILOT deberá subsanar la incidencia antes de considerar cerrado el mandato.</p>

    <h4>Estipulación Novena — Gestión de incidencias bancarias</h4>
    <p><strong>9.1 Rechazo bancario por IBAN incorrecto del usuario.</strong> La participación retorna automáticamente al estado pendiente de cobro. El sistema notifica al usuario para que corrija sus datos y reintente el cobro dentro del plazo legal. El reintento no reinicia dicho plazo.</p>
    <p><strong>9.2 Rechazo o bloqueo por control de prevención del blanqueo de capitales del banco.</strong> PARTILOT atenderá el requerimiento bancario en el plazo más breve posible, aportando la documentación justificativa del origen de los fondos, y notificará a la Entidad en el plazo máximo de cuarenta y ocho (48) horas desde su conocimiento. Si el bloqueo persiste más de diez (10) días hábiles, las partes acordarán una solución alternativa.</p>
    <p><strong>9.3 Retención judicial o embargo.</strong> Si los fondos fueran objeto de una medida cautelar, embargo o retención judicial, PARTILOT comunicará de inmediato a la Entidad la situación, aportará ante el órgano judicial la documentación que acredite que los fondos son propiedad de la Entidad, y actuará con la mayor diligencia para obtener el levantamiento de la medida.</p>
    <p><strong>9.4 Fallo técnico del sistema de PARTILOT.</strong> Si un error técnico imputable a PARTILOT provoca un pago incorrecto, PARTILOT asumirá la responsabilidad de subsanarlo, gestionando la recuperación de los fondos mal pagados o restituyendo de su propio patrimonio el importe afectado. Este supuesto es independiente de la limitación de responsabilidad general del Contrato Marco.</p>

    <h4>Estipulación Décima — Obligaciones específicas de la Entidad</h4>
    <ul>
        <li>Ingresar el importe total del mandato en la cuenta bancaria indicada, en el plazo y con el concepto especificados, sin modificación alguna.</li>
        <li>Verificar antes de la firma del presente acuerdo que el importe total es correcto y coincide con la suma de todos los premios a pagar a los Usuarios Finales.</li>
        <li>Cumplir sus obligaciones fiscales en materia de retención de IRPF sobre los premios que superen el umbral legal, antes de que PARTILOT procese el pago correspondiente.</li>
        <li>Mantener actualizada la cuenta bancaria de devolución del sobrante en la Plataforma.</li>
        <li>Cooperar con PARTILOT en la resolución de cualquier incidencia bancaria, aportando la documentación que se le requiera en el plazo más breve posible.</li>
        <li>No reclamar a PARTILOT los importes de premios no cobrados por los Usuarios Finales dentro del plazo legal, ya que dichos importes le serán devueltos como sobrante conforme a la Estipulación Octava.</li>
    </ul>

    <h4>Estipulación Undécima — Responsabilidad y limitaciones</h4>
    <p><strong>11.1</strong> PARTILOT no será responsable de: los retrasos en los pagos causados por el sistema bancario o por terceros ajenos a PARTILOT; los premios no cobrados por usuarios que no soliciten el cobro dentro del plazo legal; las consecuencias fiscales derivadas del incumplimiento por la Entidad de sus obligaciones de retención de IRPF; y los daños derivados de datos bancarios incorrectos facilitados por los usuarios.</p>
    <p><strong>11.2</strong> La responsabilidad de PARTILOT por errores técnicos propios en la ejecución de los pagos quedará limitada al importe total del mandato objeto del presente acuerdo, sin que sea exigible lucro cesante, daño emergente indirecto ni pérdidas de negocio.</p>
    <p><strong>11.3</strong> La Entidad responderá íntegramente frente a los Usuarios Finales titulares de participaciones premiadas en caso de que el mandato no pueda ejecutarse por causa imputable a la Entidad, incluyendo el incumplimiento de la obligación de ingreso en el plazo establecido.</p>

    <h4>Estipulación Duodécima — Protección de datos en el marco del mandato</h4>
    <p>
        En el contexto del presente acuerdo, PARTILOT tratará los datos personales de los Usuarios Finales (nombre, IBAN, datos de identificación) exclusivamente para la ejecución de los pagos acordados. Este tratamiento se rige por el Acuerdo de Tratamiento de Datos integrado en el Marco Legal Integral de la Plataforma. Los datos serán conservados durante el tiempo necesario para justificar el cumplimiento del mandato ante requerimientos fiscales o judiciales, y suprimidos una vez transcurridos los plazos legales de conservación obligatoria.
    </p>

    <h4>Estipulación Decimotercera — Vigencia y extinción del mandato</h4>
    <p><strong>13.1</strong> El presente acuerdo entra en vigor en el momento de su firma y se extingue automáticamente con el cierre formal del mandato regulado en la Estipulación Octava, cuando el saldo de la cuenta destinada a este mandato sea cero.</p>
    <p><strong>13.2</strong> El presente acuerdo no puede ser revocado unilateralmente por ninguna de las partes una vez firmado e ingresados los fondos. La Entidad no puede retirar los fondos de la cuenta bancaria mientras existan Usuarios Finales con participaciones premiadas pendientes de cobro dentro del plazo legal.</p>
    <p><strong>13.3</strong> El presente acuerdo vincula a la Entidad con independencia de los cambios que puedan producirse en la persona que ostente el cargo de Gestor Responsable durante su vigencia. El Gestor Responsable en cada momento asume las funciones de supervisión operativa descritas en este acuerdo, sin que ello afecte a la validez de la firma ni a las obligaciones asumidas por la Entidad a través de su Firmante Autorizado.</p>
    <p><strong>13.4</strong> El presente acuerdo es independiente del Contrato Marco de Uso de la Plataforma. La extinción del Contrato Marco no afecta a los mandatos de pago en curso, que se completarán en sus propios términos.</p>
    <p><strong>13.5</strong> El presente acuerdo se rige íntegramente por la legislación española. Para la resolución de cualquier controversia derivada del mismo, las partes se someten a los Juzgados y Tribunales de Logroño, con renuncia expresa a cualquier otro fuero.</p>

    <h4>CONFIRMACIÓN Y FIRMA</h4>
    <p>
        <strong>Acto jurídico irrevocable.</strong> La confirmación de la aceptación del presente Acuerdo y el ingreso de los fondos en la cuenta bancaria constituyen actos jurídicos irrevocables. Una vez confirmados, PARTILOT queda autorizada a ejecutar los pagos conforme a lo acordado y la Entidad no podrá revocar el mandato mientras existan pagos pendientes dentro del plazo legal de cobro. El firmante declara haber verificado el importe total, el sorteo de referencia y los datos del presente Acuerdo antes de su confirmación.
    </p>
    <p>
        El presente Acuerdo se formaliza conforme al Reglamento (UE) 910/2014 (eIDAS) y la Ley 6/2020, quedando registrado el certificado de auditoría con identidad del firmante, marca temporal certificada, dirección IP y hash SHA-256 del documento como prueba fehaciente e inalterable de la aceptación.
    </p>
    <p>
        El firmante, D./Dña. <strong>{{ $contractData['signer_name'] }}</strong>, con DNI/NIE <strong>{{ $contractData['signer_nif'] }}</strong>, en su condición de <strong>{{ $contractData['signer_role'] }}</strong> de la Entidad <strong>{{ $contractData['entity_name'] }}</strong>, ACEPTA el presente Acuerdo Específico de Mandato de Pago de Premios en todos sus términos, en nombre y por cuenta de la Entidad.
    </p>
</div>
