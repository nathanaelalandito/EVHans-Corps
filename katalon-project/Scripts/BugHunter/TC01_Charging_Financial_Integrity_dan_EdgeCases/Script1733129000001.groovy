import com.kms.katalon.core.testobject.RequestObject
import com.kms.katalon.core.testobject.TestObjectProperty
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.impl.HttpTextBodyContent
import com.kms.katalon.core.webservice.keyword.WSBuiltInKeywords as WS
import groovy.json.JsonSlurper
import internal.GlobalVariable as GlobalVariable

def sendApi = { String method, String path, String jsonBody = null, String token = null ->
    RequestObject req = new RequestObject(path)
    req.setRestUrl(GlobalVariable.apiUrl + path)
    req.setRestRequestMethod(method)
    def headers = [new TestObjectProperty('Accept', ConditionType.EQUALS, 'application/json')]
    if (jsonBody != null) {
        headers.add(new TestObjectProperty('Content-Type', ConditionType.EQUALS, 'application/json'))
        req.setBodyContent(new HttpTextBodyContent(jsonBody, 'UTF-8', 'application/json'))
    }
    if (token) {
        headers.add(new TestObjectProperty('Authorization', ConditionType.EQUALS, "Bearer ${token}"))
    }
    req.setHttpHeaderProperties(headers)
    return WS.sendRequest(req)
}

def slurper = new JsonSlurper()

// 1. Register driver baru yang bersih agar saldo, PIN, & kendaraan terisolasi
String uniq = String.valueOf(System.currentTimeMillis())
String email = "bughunter.${uniq}@test.com"
def regRes = sendApi('POST', '/register', """{"name":"Bug Hunter","email":"${email}","password":"Password123","nomor_telepon":"081234567890","alamat":"Jl. Uji","tanggal_lahir":"1996-01-01"}""")
WS.verifyResponseStatusCode(regRes, 201)

def loginRes = sendApi('POST', '/login', """{"email":"${email}","password":"Password123"}""")
WS.verifyResponseStatusCode(loginRes, 200)
String token = slurper.parseText(loginRes.getResponseText()).token

// 2. Set PIN valid, lalu uji weak PIN harus ditolak 422
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin', '{"pin":"123456","pin_confirmation":"123456"}', token), 422)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin', '{"pin":"482917","pin_confirmation":"482917"}', token), 200)

// 3. Top Up saldo 100.000 via simulasi
def methods = slurper.parseText(sendApi('GET', '/topup/methods', null, token).getResponseText()).data.methods
def methodId = methods[0].id
def topupRes = sendApi('POST', '/topup', """{"method":${methodId},"amount":100000}""", token)
WS.verifyResponseStatusCode(topupRes, 201)
String ref = slurper.parseText(topupRes.getResponseText()).data.reference
WS.verifyResponseStatusCode(sendApi('POST', "/topup/${ref}/simulate-pay", '{}', token), 200)

// 4. Cari station yang can_start == true & port Available
def stations = slurper.parseText(sendApi('GET', '/stations?availability=tersedia', null, token).getResponseText()).data
assert stations.size() > 0 : 'Harus ada minimal 1 station tersedia untuk uji charging'
def st = stations[0]
def port = st.chargers.collectMany { it.ports }.find { it.status_port == 'Available' }
assert port != null : 'Harus ada port Available'

// Map label konektor ke kode enum backend
def connMap = ['CCS2':'ccs2', 'Type 2':'type_2', 'CHAdeMO':'chademo', 'GB/T':'gbt']
String connCode = connMap.get(port.tipe_konektor, 'ccs2')
String wrongConn = (connCode == 'ccs2') ? 'chademo' : 'ccs2'

// Buat 2 kendaraan: cocok & tidak cocok konektornya
def vOk = slurper.parseText(sendApi('POST', '/vehicles', """{"merek":"Hyundai","model":"Ioniq 5","nomor_polisi":"B ${uniq.substring(uniq.length()-4)} BH","tipe_konektor":"${connCode}"}""", token).getResponseText()).data
def vBad = slurper.parseText(sendApi('POST', '/vehicles', """{"merek":"Nissan","model":"Leaf","nomor_polisi":"B ${uniq.substring(uniq.length()-4)} BD","tipe_konektor":"${wrongConn}"}""", token).getResponseText()).data

// 5. Uji anomali: konektor tidak cocok -> 422
WS.verifyResponseStatusCode(sendApi('POST', '/charging-sessions/validate', """{"id_port":${port.id_port},"id_vehicle":${vBad.id_vehicle},"target_kwh":5}""", token), 422)

// 6. Uji anomali: target kWh negatif & melebihi kapasitas baterai -> 422
WS.verifyResponseStatusCode(sendApi('POST', '/charging-sessions/estimate', """{"id_port":${port.id_port},"id_vehicle":${vOk.id_vehicle},"soc_awal":30,"target_kwh":-5}""", token), 422)
WS.verifyResponseStatusCode(sendApi('POST', '/charging-sessions/estimate', """{"id_port":${port.id_port},"id_vehicle":${vOk.id_vehicle},"soc_awal":90,"target_kwh":50}""", token), 422)

// 7. Uji prepare di koordinat valid
def prepRes = sendApi('POST', '/charging-sessions/prepare', """{"id_port":${port.id_port},"id_vehicle":${vOk.id_vehicle},"latitude":${st.latitude},"longitude":${st.longitude}}""", token)
WS.verifyResponseStatusCode(prepRes, 200)
int socAwal = slurper.parseText(prepRes.getResponseText()).data.soc_awal

// 8. Start sesi valid & cek idempotency + double-start conflict (409)
def startRes = sendApi('POST', '/charging-sessions/start', """{"id_port":${port.id_port},"id_vehicle":${vOk.id_vehicle},"soc_awal":${socAwal},"target_kwh":0.5,"pin":"482917","latitude":${st.latitude},"longitude":${st.longitude}}""", token)
WS.verifyResponseStatusCode(startRes, 201)
def sessionData = slurper.parseText(startRes.getResponseText()).data
int sessionId = sessionData.id_session
int holdAmount = sessionData.saldo_hold

// Double-start harus ditolak 409!
WS.verifyResponseStatusCode(sendApi('POST', '/charging-sessions/start', """{"id_port":${port.id_port},"id_vehicle":${vOk.id_vehicle},"soc_awal":${socAwal},"target_kwh":0.5,"pin":"482917","latitude":${st.latitude},"longitude":${st.longitude}}""", token), 409)

// Pause -> Resume
WS.verifyResponseStatusCode(sendApi('POST', "/charging-sessions/${sessionId}/pause", '{}', token), 200)
WS.verifyResponseStatusCode(sendApi('POST', "/charging-sessions/${sessionId}/resume", '{}', token), 200)

// Finish sesi & cek double-finish tidak memotong saldo 2x (harus 422)
def finRes = sendApi('POST', "/charging-sessions/${sessionId}/finish", '{}', token)
WS.verifyResponseStatusCode(finRes, 200)
def inv = slurper.parseText(finRes.getResponseText()).data
assert (inv.total_dibayar + inv.selisih_dikembalikan) == holdAmount : 'Total dibayar + selisih dikembalikan harus sama dengan saldo_hold'

WS.verifyResponseStatusCode(sendApi('POST', "/charging-sessions/${sessionId}/finish", '{}', token), 422)

// 9. Cek saldo akhir dompet konsisten: 100000 - total_dibayar, dan saldo_hold == 0
def walletAfter = slurper.parseText(sendApi('GET', '/wallet', null, token).getResponseText()).data
assert walletAfter.saldo_hold == 0 : 'saldo_hold harus kembali 0 setelah sesi selesai'
assert walletAfter.saldo == (100000 - inv.total_dibayar) : 'Saldo akhir harus tepat 100000 - total_dibayar'

// 10. Uji PIN salah 3x -> akun dompet terkunci (423)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin/verify', '{"pin":"999999"}', token), 422)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin/verify', '{"pin":"999999"}', token), 422)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin/verify', '{"pin":"999999"}', token), 423)
WS.verifyResponseStatusCode(sendApi('POST', '/wallet/pin/verify', '{"pin":"482917"}', token), 423)
