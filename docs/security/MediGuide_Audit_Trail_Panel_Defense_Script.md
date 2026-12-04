# Panel defense script — audit trail

Taglish. About two to three minutes. Use the post-hardening results. Do not say the trail is absolutely immutable, and do not say a subject-matter expert has already signed.

## Answers

**1. Absolutely immutable ba ang audit trail ng MediGuide?**

Hindi. Append-only siya sa application, at tamper-evident siya dahil sa HMAC-SHA-256. Hindi immutable ang table sa database.

**2. Puwede pa bang mag-edit o mag-delete ang privileged DBA?**

Oo. Sa isolated test, tinanggap ng MariaDB ang UPDATE at DELETE mula sa root. Na-drop din ng root ang trigger, tapos na-update ang row. Ang verification ang nakakakita ng maraming ganyang pagbabago. Hindi nito pinipigilan ang DBA mismo.

**3. Paano nadedetect ng HMAC-SHA-256 ang unauthorized modification?**

Bawat event may tag. Kasama sa computation ang actor, action, timestamp, sequence, at ang tag ng naunang event. `mediguide:audit-verify` ay nagko-compute ulit at gumagamit ng `hash_equals`. Sa AT-02, AT-03, AT-04, AT-07, at AT-12, mismatch ang resulta.

**4. Bakit kailangan ng hash chain?**

Kung hiwalay lang ang hash ng bawat row, puwedeng tanggalin ang gitnang event at hindi halata ang gap sa pinirmahang history. Ang previous tag ang nag-uugnay sa kanila. AT-05 ay nag-report ng gap sa sequence 3.

**5. Ano ang AT-09 limitation?**

Sa baseline, tinanggal ang events pagkatapos ng checkpoint, tapos ibinalik ang `audit_chain_state` sa checkpoint. 3 of 3 valid pa rin. 13 sa 14 ang pumasa, 92.86%. AT-09 ay partial, hindi successful control.

**6. Ano ang ginawang correction?**

May independent anchor file sa labas ng database. Pagkatapos mag-commit, sinusulatan iyon ng HMAC ng current head. Hindi sapat ang mas madalas na checkpoint, kaya hindi iyon ang inangking fix. Ang verification ay pumapasa lang kung ang anchor sequence ay kapantay ng chain head.

**7. Ano ang original results?**

14 executed, 13 passed, 1 partial, 0 failed. 92.86%.

**8. Ano ang post-hardening results?**

Same 14 attacks, same acceptance idea: detection is a pass. 14 passed, 0 partial, 0 failed. 100% sa 14. Hindi kasama diyan ang AT-22.

**9. Paano nahuhuli ang tail deletion?**

Inulit ang eksaktong attack. Ang checkpoint ay verified pa rin sa sequence 3. Ang anchor ay failed. Ang mensahe: “The independent anchor is ahead of the audit chain.” Sequence 5 ang first failure. Ibig sabihin, nakita ng bagong control ang truncation na hindi nakikita ng lumang checkpoint.

**10. Ano ang natitirang risk?**

May maikling window pagkatapos ng commit bago ma-flush ang file. Kapag nag-crash doon, nananatili ang event at fail-closed ang verification hanggang i-extend forward ang anchor. Hindi siya ginagalaw pabalik. Kapag hawak ng attacker ang signing key at ang anchor file, tinatanggap ng verifier ang replacement. Nangyari iyon sa test key sa AT-22, hindi sa production key. Hindi rin pinapatunayan ng attribution kung sino ang pisikal na gumamit ng account.

**11. Paano ito naka-align sa STRIDE?**

R-02 ang delete o alter ng audit history. R-01 ang pagbabago ng actor. E-03 ang kawalan ng audit write route, at sa isolated test ang restricted grants. Hindi ni-retest ang buong STRIDE model. T-01 ay clinical records, hindi itong SQL attacks.

**12. Paano ito naka-align sa approved project objectives?**

Wala sa repository ang approved manuscript. Hindi ako mag-iimbento ng objective number. Ang clinical-evaluation guide ay ibang dokumento. Ang traceability sa objective wording ay naka-blanko hanggang maibigay ang manuscript. Ang mentor action para sa attack tests at STRIDE mapping ay nagawa, at blanko pa ang pirma ng expert.
