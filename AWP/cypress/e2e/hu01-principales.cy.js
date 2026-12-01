
describe("ALKIRA HU01 - Alta aislada de inmueble y unidad", () => {
  const idPrueba = Date.now();
  const nombreInmueble = `Condominio Cypress ${idPrueba}`;
  const numeroUnidad = `CY-${idPrueba}`;

  const campo = (etiqueta) => {
    return cy
      .get('[role="dialog"] label.hu01-campo')
      .filter((index, elemento) => {
        const texto = elemento.querySelector("span")?.textContent?.trim();
        return texto === etiqueta;
      });
  };

  const comprobarRespuesta = (alias) => {
    cy.wait(alias).then(({ response }) => {
      expect(response, `Respuesta de ${alias}`).to.exist;
      expect(response.statusCode).to.be.within(200, 299);
    });
  };

  beforeEach(() => {
    cy.env(["TEST_BASE_URL", "TEST_PASSWORD"], { log: false }).then((datos) => {
      expect(datos.TEST_BASE_URL).to.match(/^http:\/\/127\.0\.0\.1:\d+$/);
      expect(datos.TEST_BASE_URL).to.eq(Cypress.config("baseUrl"));
      expect(datos.TEST_PASSWORD).to.be.a("string").and.match(/^[a-f0-9]{32}$/);
    });
    cy.visit("/");
  });

  it("HU01: alta de inmueble y unidad y persistencia real", () => {

    // ==========================================
    // 1. INICIAR SESIÓN COMO ADMINISTRADOR
    // ==========================================

    cy.contains("h2", "Iniciar sesión")
      .should("be.visible");

    cy.intercept("POST", "/api/auth/login")
      .as("login");

    cy.env(["TEST_PASSWORD"], { log: false }).then((datos) => {
      cy.get("#correo").should("be.visible").type("admin@alkira.test");
      cy.get("#contrasena").should("be.visible").type(datos.TEST_PASSWORD, { log: false });
    });

    cy.contains("button", "Ingresar").click();

    cy.wait("@login").then(({ response }) => {
      expect(response.statusCode).to.eq(200);

      expect(response.body.usuario).to.exist;

      expect(response.body.usuario.tipoUsuario)
        .to.eq("administrador");
    });

    cy.contains("button", "Propiedades")
      .should("be.visible");

    // ==========================================
    // 2. ENTRAR A PROPIEDADES
    // ==========================================

    cy.intercept("GET", "/api/inmuebles")
      .as("listarInmuebles");

    cy.contains("button", "Propiedades")
      .click();

    comprobarRespuesta("@listarInmuebles");

    cy.contains("h1", "Gestión de propiedades")
      .should("be.visible");

    const pestanas =
      'nav[aria-label="Secciones del módulo de propiedades"]';

    // ==========================================
    // 3. REGISTRAR INMUEBLE
    // ==========================================

    cy.get(pestanas)
      .contains("button", "Inmuebles")
      .click();

    cy.contains("button", "Nuevo inmueble")
      .click();

    cy.get('[role="dialog"]')
      .contains("h2", "Registrar inmueble")
      .should("be.visible");

    campo("Nombre *")
      .find("input")
      .type(nombreInmueble);

    campo("Tipo de inmueble")
      .find("select")
      .select("condominio");

    campo("Dirección *")
      .find("input")
      .type("Av. Pruebas Automatizadas 100");

    campo("Ciudad *")
      .find("input")
      .type("León");

    campo("Estado")
      .find("input")
      .type("Guanajuato");

    campo("Código postal")
      .find("input")
      .type("37000");

    campo("Descripción")
      .find("textarea")
      .type("Inmueble registrado mediante Cypress E2E");

    cy.intercept("POST", "/api/inmuebles")
      .as("crearInmueble");

    cy.contains("button", "Guardar inmueble")
      .click();

    cy.wait("@crearInmueble").then(({ request, response }) => {
      expect(response.statusCode).to.be.within(200, 299);

      expect(request.body.nombre)
        .to.eq(nombreInmueble);

      expect(request.body.tipo)
        .to.eq("condominio");

      expect(request.body.ciudad)
        .to.eq("León");
    });

    cy.contains("Inmueble registrado.")
      .should("be.visible");

    cy.contains("tr", nombreInmueble)
      .should("be.visible");

    // ==========================================
    // 4. REGISTRAR UNA UNIDAD
    // ==========================================

    cy.get(pestanas)
      .contains("button", "Unidades")
      .click();

    cy.contains("button", "Nueva unidad")
      .click();

    cy.get('[role="dialog"]')
      .contains("h2", "Registrar unidad")
      .should("be.visible");

    campo("Inmueble o torre *")
      .find("select")
      .select(nombreInmueble);

    campo("Número de unidad *")
      .find("input")
      .type(numeroUnidad);

    campo("Tipo de unidad")
      .find("select")
      .select("departamento");

    campo("Superficie (m²)")
      .find("input")
      .type("85.50");

    campo("Cajones de estacionamiento")
      .find("input")
      .clear()
      .type("1");

    cy.intercept(
      "POST",
      /\/api\/inmuebles\/\d+\/unidades$/
    ).as("crearUnidad");

    cy.contains("button", "Guardar unidad")
      .click();

    cy.wait("@crearUnidad").then(({ request, response }) => {
      expect(response.statusCode).to.be.within(200, 299);

      expect(request.body.numeroUnidad)
        .to.eq(numeroUnidad);

      expect(request.body.tipoUnidad)
        .to.eq("departamento");
    });

    cy.contains("Unidad registrada.")
      .should("be.visible");

    cy.request("GET", "/api/inmuebles").then(({ status, body }) => {
      expect(status).to.eq(200);
      const inmueble = body.inmuebles.find((registro) => registro.nombre === nombreInmueble);
      expect(inmueble, "Inmueble persistido").to.exist;
      cy.request("GET", `/api/inmuebles/${inmueble.idInmueble}/unidades`).then(({ status: codigo, body: datos }) => {
        expect(codigo).to.eq(200);
        expect(datos.unidades.some((unidad) => unidad.numeroUnidad === numeroUnidad)).to.eq(true);
      });
    });
    cy.screenshot("hu01-inmueble-unidad-persistidos");
  });
});
