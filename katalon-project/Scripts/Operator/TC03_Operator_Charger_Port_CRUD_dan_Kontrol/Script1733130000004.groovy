import com.kms.katalon.core.testobject.RequestObject
import com.kms.katalon.core.testobject.TestObjectProperty
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.impl.HttpTextBodyContent
import com.kms.katalon.core.webservice.keyword.WSBuiltInKeywords as WS
import groovy.json.JsonSlurper
import internal.GlobalVariable as GlobalVariable

def sendApi = { String method, String path, String jsonBody = null, String token = null, String stationId = null ->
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
    if (stationId) {
        headers.add(new TestObjectProperty('X-Station-Id', ConditionType.EQUALS, stationId))
    }
    req.setHttpHeaderProperties(headers)
    return WS.sendRequest(req)
}

def slurper = new JsonSlurper()
String token = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.operatorEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token
String stId = String.valueOf(slurper.parseText(sendApi('GET', '/operator/stations', null, token).getResponseText()).data[0].id_location)
String code = 'KT' + String.valueOf(System.currentTimeMillis()).substring(7)

// 1. Tambah Charger (#9), Detail (#10), Ubah (#11)
def chgRes = sendApi('POST', '/operator/storechargers', """{"kode_perangkat":"${code}","merek_model":"ABB Terra 54","kap_tot_kw":50,"status_mesin":"Active","alasan":"Tambah charger uji Katalon."}""", token, stId)
WS.verifyResponseStatusCode(chgRes, 201)
int chgId = slurper.parseText(chgRes.getResponseText()).data.id_charger

WS.verifyResponseStatusCode(sendApi('GET', "/operator/chargers/${chgId}", null, token, stId), 200)
WS.verifyResponseStatusCode(sendApi('PUT', "/operator/chargers/${chgId}", '{"merek_model":"ABB Terra 120","kap_tot_kw":120,"alasan":"Upgrade daya uji Katalon."}', token, stId), 200)

// 2. Tambah Port (#15), Ubah Port (#16), Kontrol Port (#17, #21)
def portRes = sendApi('POST', '/operator/storeports', """{"id_charger":${chgId},"tipe_konektor":"ccs2","tipe_charging":"DC","daya_maks_kw":50,"alasan":"Tambah port uji Katalon."}""", token, stId)
WS.verifyResponseStatusCode(portRes, 201)
int portId = slurper.parseText(portRes.getResponseText()).data.id_port

WS.verifyResponseStatusCode(sendApi('PUT', "/operator/ports/${portId}", '{"daya_maks_kw":60,"alasan":"Ubah daya port."}', token, stId), 200)
WS.verifyResponseStatusCode(sendApi('POST', "/operator/port/${portId}/stop", '{"alasan":"Matikan port sementara."}', token, stId), 200)
WS.verifyResponseStatusCode(sendApi('POST', "/operator/port/${portId}/start", '{"alasan":"Aktifkan port kembali."}', token, stId), 200)

// 3. Kontrol Charger Start / Maintenance / Stop (#12, #13, #18, #19, #20)
WS.verifyResponseStatusCode(sendApi('POST', "/operator/charger/${chgId}/maintenance", '{"alasan":"Pemeliharaan berkala."}', token, stId), 200)
WS.verifyResponseStatusCode(sendApi('POST', "/operator/charger/${chgId}/start", '{"alasan":"Aktifkan kembali."}', token, stId), 200)
WS.verifyResponseStatusCode(sendApi('POST', "/operator/charger/${chgId}/stop", '{"alasan":"Nonaktifkan untuk hapus."}', token, stId), 200)

// 4. Hapus Charger langsung (Excel #14: charger terhapus beserta port-nya tanpa blocker!)
WS.verifyResponseStatusCode(sendApi('DELETE', "/operator/delchargers/${chgId}", '{"alasan":"Pembersihan data uji Katalon."}', token, stId), 200)
