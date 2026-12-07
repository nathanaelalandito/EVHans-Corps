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
String admToken = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.adminEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token

// 1. Laporan & Filter Periode (#24, #25)
String today = java.time.LocalDate.now().toString()
String monthAgo = java.time.LocalDate.now().minusDays(30).toString()
WS.verifyResponseStatusCode(sendApi('GET', "/operations/reports?from=${monthAgo}&to=${today}", null, admToken), 200)

// 2. Audit Log & Filter (#27, #28)
WS.verifyResponseStatusCode(sendApi('GET', '/operations/audit-logs?entitas=station', null, admToken), 200)

// 3. System Config (#29, #30): baca lalu simpan ulang nilai semula
def cfg = slurper.parseText(sendApi('GET', '/operations/config', null, admToken).getResponseText()).data
int origRadius = (cfg.arrival_radius_m ?: 200) as int
boolean origReq = (cfg.require_arrival != null) ? cfg.require_arrival : true

WS.verifyResponseStatusCode(sendApi('PUT', '/operations/config', """{"require_arrival":${origReq},"arrival_radius_m":350,"alasan":"Uji ubah konfigurasi Katalon."}""", admToken), 200)
WS.verifyResponseStatusCode(sendApi('PUT', '/operations/config', """{"require_arrival":${origReq},"arrival_radius_m":${origRadius},"alasan":"Kembalikan konfigurasi semula."}""", admToken), 200)
