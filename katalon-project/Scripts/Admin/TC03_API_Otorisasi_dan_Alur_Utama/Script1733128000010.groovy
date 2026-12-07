import com.kms.katalon.core.testobject.RequestObject
import com.kms.katalon.core.testobject.TestObjectProperty
import com.kms.katalon.core.testobject.ConditionType
import com.kms.katalon.core.testobject.impl.HttpTextBodyContent
import com.kms.katalon.core.webservice.keyword.WSBuiltInKeywords as WS
import groovy.json.JsonSlurper
import internal.GlobalVariable as GlobalVariable

def postJson(String path, String jsonBody, String token = null) {
    RequestObject req = new RequestObject(path)
    req.setRestUrl(GlobalVariable.apiUrl + path)
    req.setRestRequestMethod('POST')
    def headers = [
        new TestObjectProperty('Accept', ConditionType.EQUALS, 'application/json'),
        new TestObjectProperty('Content-Type', ConditionType.EQUALS, 'application/json')
    ]
    if (token) {
        headers.add(new TestObjectProperty('Authorization', ConditionType.EQUALS, "Bearer ${token}"))
    }
    req.setHttpHeaderProperties(headers)
    req.setBodyContent(new HttpTextBodyContent(jsonBody, 'UTF-8', 'application/json'))
    return WS.sendRequest(req)
}

def getJson(String path, String token = null) {
    RequestObject req = new RequestObject(path)
    req.setRestUrl(GlobalVariable.apiUrl + path)
    req.setRestRequestMethod('GET')
    def headers = [new TestObjectProperty('Accept', ConditionType.EQUALS, 'application/json')]
    if (token) {
        headers.add(new TestObjectProperty('Authorization', ConditionType.EQUALS, "Bearer ${token}"))
    }
    req.setHttpHeaderProperties(headers)
    return WS.sendRequest(req)
}

def slurper = new JsonSlurper()

// 1. Login Driver & cek /vehicles + /stations
def drvLogin = postJson('/login', """{"email":"${GlobalVariable.driverEmail}","password":"${GlobalVariable.demoPassword}"}""")
WS.verifyResponseStatusCode(drvLogin, 200)
String drvToken = slurper.parseText(drvLogin.getResponseText()).token

WS.verifyResponseStatusCode(getJson('/vehicles', drvToken), 200)
WS.verifyResponseStatusCode(getJson('/stations?availability=tersedia', drvToken), 200)

// 2. Login Operator & pastikan ditolak 403 di endpoint khusus Admin
def opsLogin = postJson('/login', """{"email":"${GlobalVariable.operatorEmail}","password":"${GlobalVariable.demoPassword}"}""")
WS.verifyResponseStatusCode(opsLogin, 200)
String opsToken = slurper.parseText(opsLogin.getResponseText()).token

WS.verifyResponseStatusCode(getJson('/operations/payment-methods', opsToken), 403)
WS.verifyResponseStatusCode(getJson('/operations/drivers', opsToken), 403)

// 3. Login Admin & pastikan sukses 200 di endpoint Admin
def admLogin = postJson('/login', """{"email":"${GlobalVariable.adminEmail}","password":"${GlobalVariable.demoPassword}"}""")
WS.verifyResponseStatusCode(admLogin, 200)
String admToken = slurper.parseText(admLogin.getResponseText()).token

WS.verifyResponseStatusCode(getJson('/operations/payment-methods', admToken), 200)
WS.verifyResponseStatusCode(getJson('/operations/audit-logs', admToken), 200)
WS.verifyResponseStatusCode(getJson('/operations/config', admToken), 200)
