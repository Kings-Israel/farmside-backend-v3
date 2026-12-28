# Offers: frontend handbook

Farmside staff add offers, such as discounts and seasonal deals, in the dashboard. This handbook explains how to show them on the website.

The API only returns offers that should be visible today. It leaves out offers that are switched off, haven't started or have ended, so the website doesn't need to check dates.

## Get the offers

```
GET {API_URL}/api/offers
Accept: application/json
```

`{API_URL}` is the same backend address the website already uses for `/api/web-content` and `/api/web-media`. No login or key is needed, and the endpoint can be called from the browser on any domain. It takes no parameters.

The response is `200 OK` with an array:

```json
[
    {
        "id": 1,
        "title": "Festive family shoot",
        "discount_label": "20% off",
        "description": "Book a family session in December and save.",
        "terms": "New bookings only.",
        "promo_code": "FESTIVE20",
        "button_label": "Book now",
        "button_url": "/booking",
        "image_url": "https://api.example.com/api/offers/1/images/yiei2ru17z8rsyrgkmhr.jpg",
        "starts_on": "2026-12-01",
        "ends_on": "2027-01-31",
        "is_featured": true
    }
]
```

When there are no offers, the array is empty: `[]`.

Offers arrive in display order, with featured ones first and then the newest. Keep that order.

## Fields

Every field is always present. Only `id`, `title` and `is_featured` are sure to have a value. The rest can be `null`, so hide that part of the design when they are.

| Field | Type | What it is |
| --- | --- | --- |
| `id` | number | Identifies the offer. Use it as the list key. |
| `title` | string, up to 255 characters | The offer's name. |
| `discount_label` | string or null, up to 40 characters | Ready-to-show text such as "20% off". It isn't a number, so don't calculate prices from it. |
| `description` | string or null, up to 2,000 characters | Plain text. May contain line breaks. |
| `terms` | string or null, up to 2,000 characters | Terms and conditions. Plain text, may contain line breaks. |
| `promo_code` | string or null, up to 40 characters | A code for the customer to mention when booking. |
| `button_label` | string or null, up to 40 characters | Text for the button. |
| `button_url` | string or null | Where the button goes. Set whenever `button_label` is set. |
| `image_url` | string or null | Full address of a JPEG, at most 2,048 pixels on its longest side. Any shape. |
| `starts_on` | `YYYY-MM-DD` or null | First day of the offer. |
| `ends_on` | `YYYY-MM-DD` or null | Last day of the offer, included. `null` means no end date. |
| `is_featured` | boolean | Staff want this offer to stand out. More than one offer can be featured. |

## What to build

1. **A site-wide banner** for the first offer, only if its `is_featured` is `true`. Show the `title`, the `discount_label` and the button. Let visitors close it, and remember the closed offer's `id` so that a different offer still appears.
2. **An offers section** listing every offer, with the image, discount, title, description, promo code, end date, terms and button.

Placement and styling are up to the design team.

### Rules

- **No offers:** hide the banner and the whole section, including its heading.
- **Request fails:** treat it as no offers. The rest of the page must keep working.
- **Text:** insert it as text, never as HTML. Use `white-space: pre-line` to keep line breaks in `description` and `terms`.
- **Buttons:** a `button_url` starting with `/` is a page on the website, so open it with the site's router. One starting with `http://` or `https://` is a full address, so use a normal link.
- **Images:** crop with `object-fit: cover`, since images can be any shape. The image has no description of its own, so use `alt=""` when the title is shown next to it.
- **Dates:** `new Date("2027-01-31")` is read as UTC and can show the day before. Use `new Date("2027-01-31T00:00:00")` for display.
- **Caching:** if the site caches responses or is built statically, refresh offers at least once an hour. Image addresses change with each new image, so images can be cached for good.

## Example

```js
export async function getOffers() {
    try {
        const response = await fetch(`${API_URL}/api/offers`, { headers: { Accept: 'application/json' } });
        return response.ok ? await response.json() : [];
    } catch {
        return [];
    }
}

const offers = await getOffers();
const banner = offers[0]?.is_featured ? offers[0] : null;

const endDate = (offer) =>
    offer.ends_on && new Date(`${offer.ends_on}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'long', year: 'numeric' });
```

## Tell staff which offer a booking came from

When a visitor books after choosing an offer, add it to `event_details` in the existing booking request. Staff then see it when they open the booking in the dashboard.

```
POST {API_URL}/api/bookings
Content-Type: application/json
Accept: application/json
```

```json
{
    "event_name": "Asha and Tom",
    "email": "asha@example.com",
    "phone_number": "0700000000",
    "event_date": "2027-02-14",
    "location": "Farmside",
    "event_type": "Photo Shoot",
    "event_details": {
        "offer": "Festive family shoot",
        "promo_code": "FESTIVE20"
    }
}
```

- If the form already sends `event_details`, add `offer` and `promo_code` to it and keep the rest.
- Don't add `offer` or `promo_code` at the top level. The booking would fail with a server error.
- The backend doesn't check promo codes or apply discounts. Staff do that when they confirm the booking, so don't tell visitors that a code was accepted.

A saved booking returns `201`. Missing or invalid fields return `422` with messages for each field:

```json
{ "email": ["The email field is required."] }
```

## Before you launch

- [ ] No offers: no banner, heading or empty space
- [ ] An offer with only a title
- [ ] An offer with every field filled in, including long text
- [ ] Several offers, with and without a featured one
- [ ] Buttons to a page on the site and to another website
- [ ] The API is unreachable: the page still works
- [ ] A booking made from an offer shows the offer in the dashboard

To test, ask a member of staff to add offers under **Offers** in the dashboard. An offer appears in the API as soon as it's saved, if it's switched on and today is within its dates. Days begin and end at midnight UTC.
