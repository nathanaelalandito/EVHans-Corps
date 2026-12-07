import com.kms.katalon.core.testobject.RequestObject
import com.kms.katalon.core.testobject.TestObjectProperty
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.TestObject
import com.kms.katalon.core.testobject.impl.HttpTextBodyContent
import com.kms.katalon.core.webservice.keyword.WSBuiltInKeywords as WS
import com.kms.katalon.core.webui.keyword.WebUiBuiltInKeywords as WebUI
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
String token = slurper.parseText(sendApi('POST', '/login', """{"email":"${GlobalVariable.driverEmail}","password":"${GlobalVariable.demoPassword}"}""").getResponseText()).token

// 1. Urutan jarak terdekat (#13) & filter konektor (#12)
def stations = slurper.parseText(sendApi('GET', '/stations?connector=ccs2&lat=-7.7956&lng=110.3695', null, token).getResponseText()).data
assert stations.size() > 0
for (int i = 1; i < stations.size(); i++) {
    assert stations[i].jarak_km >= stations[i - 1].jarak_km : 'Station harus terurut dari jarak terdekat'
}

// 2. Uji prepare di luar radius GPS (#21) bila require_arrival aktif
def cfg = slurper.parseText(sendApi('GET', '/charging-settings', null, token).getResponseText()).data
if (cfg.require_arrival) {
    def st = stations.find { it.can_start }
    if (st) {
        def port = st.chargers.collectMany { it.ports }.find { it.status_port == 'Available' }
        def vehs = slurper.parseText(sendApi('GET', '/vehicles', null, token).getResponseText()).data
        if (port && vehs.size() > 0) {
            WS.verifyResponseStatusCode(sendApi('POST', '/charging-sessions/prepare', """{"id_port":${port.id_port},"id_vehicle":${vehs[0].id_vehicle},"latitude":0.0,"longitude":0.0}""", token), 422)
        }
    }
}

// 3. Uji tampilan peta Leaflet (#15) di WebUI
def byCss = { String css ->
    TestObject to = new TestObject(css)
    to.addProperty('css', ConditionType.EQUALS, css)
    return to
}
WebUI.openBrowser('')
WebUI.maximizeWindow()
WebUI.navigateToUrl(GlobalVariable.baseUrl)
WebUI.waitForElementVisible(byCss('#welcome-email'), 10)
WebUI.setText(byCss('#welcome-email'), GlobalVariable.driverEmail)
WebUI.setText(byCss('#welcome-password'), GlobalVariable.demoPassword)
WebUI.click(byCss('form.welcome-login-form button[type="submit"]'))
WebUI.waitForElementVisible(byCss('.leaflet-container'), 15)
WebUI.verifyElementPresent(byCss('.leaflet-marker-icon'), 10)
WebUI.closeBrowser()
