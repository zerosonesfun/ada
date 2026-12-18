# Candidate Status Requirements & Recommendations

## Summary

**No status names are strictly required**, but the system works best when certain statuses are configured. The system uses intelligent fallbacks when specific statuses aren't found.

## How the System Works

### 1. **Default Statuses (Fallback)**
If no custom statuses are configured, the system uses these defaults:
- Review
- Screened
- Interview
- Offer
- Hired
- Rejected

### 2. **Smart Status Detection**

The system uses helper functions that intelligently find statuses:

#### `get_first_status()`
- **Returns:** The first status in your configured list
- **Required:** ✅ **YES** - At least one status must exist
- **Fallback:** Returns empty string if no statuses configured
- **Used for:** New candidate assignments

#### `get_rejected_status()`
- **Returns:** Status with "rejected" in name/slug (case-insensitive)
- **Required:** ❌ **NO** - Not required
- **Fallback:** If not found, uses the **last status** in your list
- **Used for:** 
  - Rejecting candidates (Game Mode, knockout questions)
  - Filtering rejected candidates from dashboard stats
  - Excluding finished candidates from Game Mode

#### `get_hired_status()`
- **Returns:** Status with "hire" or "hired" in name/slug (case-insensitive)
- **Required:** ❌ **NO** - Not required
- **Fallback:** Returns empty string if not found
- **Used for:**
  - Hiring candidates (Game Mode hire button)
  - Dashboard "hires this month" statistics
  - Filtering finished candidates from Game Mode

## Recommendations for Admins

### Minimum Setup
1. **At least one status** - Required for the system to function
   - This becomes the default "first status" for new candidates

### Recommended Setup
For best functionality, configure statuses that include:

1. **A "rejected" status** (recommended but not required)
   - **Name examples:** "Rejected", "Not Selected", "Declined", "Rejected Candidate"
   - **Slug examples:** `rejected`, `not-selected`, `declined`
   - **Why:** Without this, rejected candidates will be assigned to your last status, which may not be ideal

2. **A "hired" status** (recommended but not required)
   - **Name examples:** "Hired", "Offer Accepted", "Onboarded", "Hired Candidate"
   - **Slug examples:** `hired`, `offer-accepted`, `onboarded`
   - **Why:** 
     - Game Mode "Hire" button won't work without it
     - Dashboard "hires this month" stat won't track properly
     - Finished candidate filtering in Game Mode won't work correctly

3. **A starting status** (required - automatically the first one)
   - **Name examples:** "Review", "New", "Application Received", "Initial Review"
   - **Why:** This is where all new candidates start

## What Happens Without Recommended Statuses?

### Without a "Rejected" Status:
- ✅ System still works
- ⚠️ Rejected candidates get assigned to your **last status** in the list
- ⚠️ Dashboard stats may include rejected candidates in active counts
- ⚠️ Game Mode may show "finished" candidates that aren't actually rejected

### Without a "Hired" Status:
- ✅ System still works
- ⚠️ Game Mode "Hire" button won't do anything (returns empty)
- ⚠️ Dashboard "hires this month" stat will be 0
- ⚠️ Game Mode may show "finished" candidates that aren't actually hired

## Examples

### Example 1: Minimal Setup (Works, but limited)
```
1. Application Received
2. Interview
3. Offer
```
- ✅ New candidates → "Application Received"
- ⚠️ Rejections → "Offer" (last status)
- ⚠️ Hiring → Not available

### Example 2: Recommended Setup
```
1. Application Received
2. Phone Screen
3. Interview
4. Offer
5. Hired
6. Rejected
```
- ✅ New candidates → "Application Received"
- ✅ Rejections → "Rejected"
- ✅ Hiring → "Hired"
- ✅ All features work optimally

### Example 3: Custom Names (Works fine!)
```
1. New Application
2. Initial Review
3. Technical Interview
4. Final Interview
5. Offer Extended
6. Offer Accepted (contains "hire" - will be detected!)
7. Not Selected (contains "rejected" - will be detected!)
```
- ✅ New candidates → "New Application"
- ✅ Rejections → "Not Selected" (detected via "rejected" in name)
- ✅ Hiring → "Offer Accepted" (detected via "hire" in name)

## Important Notes

1. **Case-Insensitive Matching:** The system searches for "rejected" or "hire"/"hired" in status names/slugs regardless of case
   - "REJECTED" ✅
   - "Rejected" ✅
   - "rejected" ✅
   - "Not Rejected Yet" ✅ (contains "rejected")

2. **Partial Matching:** The words "rejected" or "hire"/"hired" can appear anywhere in the name or slug
   - "Candidate Rejected" ✅
   - "Rejected - No Fit" ✅
   - "Hired Candidate" ✅
   - "Offer Accepted (Hired)" ✅

3. **Order Matters:** 
   - First status = default for new candidates
   - Last status = fallback for rejections (if no "rejected" status found)

4. **Empty Status Lists:** If you delete all statuses, the system falls back to default statuses (Review, Screened, Interview, Offer, Hired, Rejected)

## Testing Your Configuration

After configuring statuses, test:
1. ✅ Submit a new application → Should get first status
2. ✅ Reject a candidate → Should go to "rejected" status (or last if none found)
3. ✅ Hire a candidate (Game Mode) → Should go to "hired" status (or nothing if none found)
4. ✅ Check dashboard stats → Should properly exclude rejected/hired candidates

